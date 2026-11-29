<?php

namespace App\Services\Chat;

use App\Enums\UserRole;
use App\Events\ConversationUpdated;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ModerationLog;
use App\Models\Property;
use App\Models\User;
use App\Services\Activity\NotificationService;
use App\Services\Moderation\ChatModerationService;
use Illuminate\Support\Facades\DB;

class ChatService
{
    public function __construct(
        private ChatModerationService $moderation,
        private NotificationService $notifications,
    ) {}

    public function open(User $user, array $data): Conversation
    {
        return DB::transaction(function () use ($user, $data) {
            $user = User::lockForUpdate()->findOrFail($user->id);
            abort_unless($user->isActiveAndVerified(), 403);

            if ($data['type'] === 'property') {
                abort_unless($user->role === UserRole::SEEKER, 403);

                $property = Property::visible()->findOrFail($data['property_id']);
                $key = hash('sha256', 'property:'.$property->id.':'.$user->id);
                $other = $property->owner_id;
            } else {
                abort_if($user->role === UserRole::ADMIN, 403);

                $property = null;
                $key = hash('sha256', 'support:'.$user->id);
                $other = null;
            }

            // A seeker and a property share one conversation; support is one per user.
            $existing = Conversation::where('conversation_key', $key)->first();

            if ($existing) {
                return $existing;
            }

            if ($other === null) {
                $other = User::where('role', UserRole::ADMIN->value)
                    ->activeAndVerified()
                    ->orderBy('id')
                    ->value('id');
            }

            abort_unless($other, 503, 'Support is not available.');

            $conversation = new Conversation();
            $conversation->forceFill([
                'type' => $data['type'],
                'property_id' => $property?->id,
                'participant_one_id' => $user->id,
                'participant_two_id' => $other,
                'conversation_key' => $key,
                'status' => 'open',
            ])->save();

            ConversationUpdated::dispatch($conversation);

            return $conversation->refresh();
        }, 3);
    }

    public function send(User $user, int $id, array $data): array
    {
        // Serialize sends per conversation so moderation sees earlier delivered messages.
        return DB::transaction(function () use ($user, $id, $data) {
            $conversation = Conversation::forUser($user->id)->lockForUpdate()->findOrFail($id);
            abort_unless($conversation->status === 'open', 409);

            $other = $conversation->participant_one_id === $user->id
                ? $conversation->participant_two_id
                : $conversation->participant_one_id;

            $activeParticipants = User::whereIn('id', [$user->id, $other])
                ->activeAndVerified()
                ->count();
            abort_unless($activeParticipants === 2, 403);

            // Retrying a request must not create or deliver a second message.
            $existing = $conversation->messages()
                ->where('sender_id', $user->id)
                ->where('client_message_id', $data['client_message_id'])
                ->first();

            if ($existing) {
                $changed = $existing->body !== $data['body']
                    || $existing->reply_to_id !== ($data['reply_to_id'] ?? null);
                abort_if($existing->isDelivered() && $changed, 409);

                return [$existing, false];
            }

            if (isset($data['reply_to_id'])) {
                $conversation->messages()->delivered()->findOrFail($data['reply_to_id']);
            }

            $result = $this->moderate($conversation, $user, $data['body']);
            $status = match ($result['decision']) {
                'allow' => 'allowed',
                'block' => 'blocked',
                default => 'failed',
            };
            $allowed = $status === 'allowed';

            $message = new Message();
            $message->forceFill([
                'conversation_id' => $id,
                'sender_id' => $user->id,
                'client_message_id' => $data['client_message_id'],
                'reply_to_id' => $data['reply_to_id'] ?? null,
                'body' => $allowed ? $data['body'] : null,
                'moderation_status' => $status,
                'sent_at' => $allowed ? now() : null,
            ])->save();

            $this->logModeration($message, $result);

            if ($allowed) {
                $conversation->last_message_at = now();
                $conversation->save();

                $this->notifications->send(
                    $other, 'chat_message', 'New message',
                    'You have a new Baytak message.',
                    ['conversation_id' => $id], 'message:'.$message->id,
                );

                ConversationUpdated::dispatch($conversation);
            }

            return [$message->refresh(), true];
        }, 1);
    }

    private function moderate(Conversation $conversation, User $user, string $body): array
    {
        $historyQuery = $conversation->messages()->delivered();
        $stats = (clone $historyQuery)
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(LENGTH(body)),0) AS bytes')
            ->first();

        // Estimate history size before loading it. Never silently drop earlier messages.
        $estimatedBytes = (int) $stats->bytes + strlen($body) + ((int) $stats->n * 80);

        if ($estimatedBytes > config('baytak_ai.max_context_bytes')) {
            return ['decision' => 'error', 'source' => 'ai', 'category' => 'context_limit'];
        }

        $history = $historyQuery->orderBy('id')->get(['sender_id', 'body'])
            ->map(fn (Message $message) => [
                'sender' => $message->sender_id === $user->id ? 'self' : 'other',
                'body' => $message->body,
            ])->all();

        return $this->moderation->classify($history, $body);
    }

    private function logModeration(Message $message, array $result): void
    {
        // Retain decision metadata, not the rejected contact details themselves.
        (new ModerationLog())->forceFill([
            'user_id' => $message->sender_id,
            'moderatable_type' => 'message',
            'moderatable_id' => $message->id,
            'source' => $result['source'],
            'decision' => $result['decision'],
            'category' => $result['category'],
            'model_name' => $result['source'] === 'ai' ? config('baytak_ai.model') : null,
            'review_status' => $message->moderation_status === 'blocked' ? 'pending' : 'not_required',
        ])->save();
    }
}
