<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReviewResource;
use App\Models\Property;
use App\Models\Review;
use App\Services\Community\ReviewService;
use App\Support\ApiResponse;
use App\Support\PaginatedResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $service) {}

    public function index(Request $request, int $property)
    {
        Property::visible()->findOrFail($property);
        $data = $request->validate($this->paginationRules());
        $page = Review::where('property_id', $property)->published()
            ->latest('published_at')->latest('id')->paginate($data['per_page'] ?? 15);

        return ApiResponse::success(PaginatedResponse::data(
            $page,
            ReviewResource::collection($page->getCollection())->resolve($request),
        ));
    }

    public function mine(Request $request)
    {
        $data = $request->validate($this->paginationRules());
        $user = $request->user();
        $query = Review::query();

        if ($user->role === UserRole::OWNER) {
            $query->whereHas('property', fn ($property) => $property->where('owner_id', $user->id))->published();
        } else {
            $query->where('seeker_id', $user->id);
        }

        return ApiResponse::success(PaginatedResponse::data($query->latest('id')->paginate($data['per_page'] ?? 15)));
    }

    public function adminIndex(Request $request)
    {
        $data = $request->validate([
            'status' => ['sometimes', 'in:pending,published,rejected,hidden'],
            'reply_status' => ['sometimes', 'in:pending,published,rejected,hidden'],
            'property_id' => ['sometimes', 'integer', 'min:1'],
            ...$this->paginationRules(),
        ]);
        $query = Review::query();

        foreach (['status', 'property_id'] as $field) {
            if (isset($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }
        if (isset($data['reply_status'])) {
            $query->where('owner_reply_status', $data['reply_status']);
        }

        return ApiResponse::success(PaginatedResponse::data($query->latest('id')->paginate($data['per_page'] ?? 15)));
    }

    public function store(Request $request, int $booking)
    {
        $review = $this->service->create($request, $booking, $this->validated($request));

        return ApiResponse::success($review, status: 201);
    }

    public function update(Request $request, int $review)
    {
        return ApiResponse::success($this->service->edit($request, $review, $this->validated($request)));
    }

    public function destroy(Request $request, int $review)
    {
        $this->service->delete($request, $review);

        return ApiResponse::success(message: 'Review removed.');
    }

    public function reply(Request $request, int $review)
    {
        $data = $request->validate(['reply' => ['required', 'string', 'max:2000']]);

        return ApiResponse::success($this->service->reply($request, $review, $data['reply']));
    }

    public function moderate(Request $request, int $review)
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['published', 'rejected', 'hidden'])],
            'target' => ['sometimes', 'in:review,reply'],
        ]);

        return ApiResponse::success($this->service->moderate($request, $review, $data['decision'], $data['target'] ?? 'review'));
    }

    private function validated(Request $request): array
    {
        $rules = [
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ];
        foreach (array_slice(Review::RATINGS, 1) as $field) {
            $rules[$field] = ['nullable', 'integer', 'between:1,5'];
        }

        return $request->validate($rules);
    }

    private function paginationRules(): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
