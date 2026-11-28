<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Admin\UserAdministrationService;
use App\Support\ApiResponse;
use App\Support\PaginatedResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
    public function __construct(private readonly UserAdministrationService $service) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'role' => ['sometimes', Rule::enum(UserRole::class)],
            'status' => ['sometimes', Rule::enum(UserStatus::class)],
            'verified' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = User::query();

        if (isset($data['role'])) {
            $query->where('role', $data['role']);
        }

        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }

        if (array_key_exists('verified', $data)) {
            if ($data['verified']) {
                $query->whereNotNull('email_verified_at');
            } else {
                $query->whereNull('email_verified_at');
            }
        }

        if (!empty($data['q'])) {
            $term = '%'.addcslashes($data['q'], '%_\\').'%';
            $query->where(function ($query) use ($term) {
                $query->where('full_name', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        $page = $query->latest('id')->paginate($data['per_page'] ?? 15);
        $items = UserResource::collection($page->getCollection())->resolve($request);

        return ApiResponse::success(PaginatedResponse::data($page, $items));
    }

    public function show(Request $request, int $user): JsonResponse
    {
        $account = User::findOrFail($user);

        return ApiResponse::success(UserResource::make($account)->resolve($request));
    }

    public function status(Request $request, int $user): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(UserStatus::class)],
        ]);

        $account = $this->service->changeStatus($request, $user, UserStatus::from($data['status']));

        return ApiResponse::success(UserResource::make($account)->resolve($request));
    }
}
