<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\ConversationUpdated;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\MessageReaction;
use App\Models\ModerationLog;
use App\Services\Chat\ChatService;
use App\Support\ApiResponse;
use App\Support\PaginatedResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ChatController extends Controller
{
    public function __construct(private ChatService $chat) {}

    public function index(Request $request)
    {
        $data = $this->page($request);
        $conversations = Conversation::forUser($request->user()->id)
            ->with(['participantOne:id,full_name', 'participantTwo:id,full_name'])
            ->latest('last_message_at')
            ->latest('id')
            ->paginate($data['per_page'] ?? 15);

        return ApiResponse::success(PaginatedResponse::data($conversations));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['property', 'support'])],
            'property_id' => ['required_if:type,property', 'prohibited_if:type,support', 'integer', 'exists:properties,id'],
        ]);

        $conversation = $this->chat->open($request->user(), $data);
        $conversation->load(['participantOne:id,full_name', 'participantTwo:id,full_name']);

        return ApiResponse::success($conversation, status: $conversation->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, int $conversation)
    {
        $chat = Conversation::forUser($request->user()->id)
            ->with(['participantOne:id,full_name', 'participantTwo:id,full_name'])
            ->findOrFail($conversation);

        return ApiResponse::success($chat);
    }

    public function messages(Request $request, int $conversation)
    {
        $data = $this->page($request);
        $chat = Conversation::forUser($request->user()->id)->findOrFail($conversation);
        $messages = $chat->messages()->delivered()
            ->with('reactions')
            ->latest('id')
            ->paginate($data['per_page'] ?? 30);

        return ApiResponse::success(PaginatedResponse::data($messages));
    }

    public function send(Request $request, int $conversation)
    {
        $data = $request->validate([
            'client_message_id' => ['required', 'uuid'],
            'body' => ['required', 'string', 'max:2000'],
            'reply_to_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $data['reply_to_id'] = isset($data['reply_to_id']) ? (int) $data['reply_to_id'] : null;

        [$message, $created] = $this->chat->send($request->user(), $conversation, $data);

        if ($message->moderation_status === 'blocked') {
            return ApiResponse::error('Message blocked. Keep communication inside Baytak and edit your message.', 422);
        }

        if (!$message->isDelivered()) {
            return ApiResponse::error('Message moderation unavailable or conversation context limit reached. Message was not delivered.', 503);
        }

        return ApiResponse::success($message, status: $created ? 201 : 200);
    }

    public function read(Request $request, int $conversation)
    {
        $chat = Conversation::forUser($request->user()->id)->findOrFail($conversation);
        $field = $chat->participant_one_id === $request->user()->id
            ? 'participant_one_last_read_at'
            : 'participant_two_last_read_at';

        $chat->forceFill([$field => now()])->save();

        return ApiResponse::success(message: 'Conversation marked as read.');
    }

    public function react(Request $request, int $conversation, int $message)
    {
        $data = $request->validate([
            'emoji' => ['required', Rule::in(['👍', '❤️', '😂', '😮', '😢', '🙏'])],
        ]);
        $chat = Conversation::forUser($request->user()->id)->findOrFail($conversation);
        abort_unless($chat->status === 'open', 409);

        $delivered = $chat->messages()->delivered()->findOrFail($message);
        MessageReaction::upsert([[
            'message_id' => $delivered->id,
            'user_id' => $request->user()->id,
            'emoji' => $data['emoji'],
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['message_id', 'user_id'], ['emoji', 'updated_at']);

        ConversationUpdated::dispatch($chat);

        return ApiResponse::success($delivered->reactions()->get());
    }

    public function unreact(Request $request, int $conversation, int $message)
    {
        $chat = Conversation::forUser($request->user()->id)->findOrFail($conversation);
        $deleted = $chat->messages()->delivered()->findOrFail($message)
            ->reactions()->where('user_id', $request->user()->id)->delete();

        if ($deleted) {
            ConversationUpdated::dispatch($chat);
        }

        return ApiResponse::success();
    }

    public function moderation(Request $request)
    {
        $data = $request->validate([
            'decision' => ['sometimes', Rule::in(['allow', 'block', 'error'])],
            'review_status' => ['sometimes', Rule::in(['pending', 'resolved', 'not_required'])],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = ModerationLog::query();

        foreach (['decision', 'review_status'] as $key) {
            if (isset($data[$key])) {
                $query->where($key, $data[$key]);
            }
        }

        return ApiResponse::success(PaginatedResponse::data($query->latest('id')->paginate($data['per_page'] ?? 15)));
    }

    public function resolve(Request $request, int $log)
    {
        $record = ModerationLog::findOrFail($log);
        $record->forceFill([
            'review_status' => 'resolved',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ])->save();

        return ApiResponse::success($record);
    }

    public function adminConversations(Request $request)
    {
        $data = $this->page($request);
        $conversations = Conversation::latest('id')->paginate($data['per_page'] ?? 15);

        return ApiResponse::success(PaginatedResponse::data($conversations));
    }

    public function close(Request $request, int $conversation)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['open', 'closed'])],
        ]);

        $chat = DB::transaction(function () use ($conversation, $data) {
            $chat = Conversation::lockForUpdate()->findOrFail($conversation);
            $chat->status = $data['status'];
            $chat->save();

            if ($chat->wasChanged('status')) {
                ConversationUpdated::dispatch($chat);
            }

            return $chat;
        }, 3);

        return ApiResponse::success($chat);
    }

    private function page(Request $request): array
    {
        return $request->validate([
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
    }
}
