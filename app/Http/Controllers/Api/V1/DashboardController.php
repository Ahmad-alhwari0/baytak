<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Services\Activity\DashboardService;
use App\Support\ApiResponse;
use App\Support\PaginatedResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $service) {}

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate(['days' => ['sometimes', 'integer', 'between:1,90']]);
        $user = $request->user();
        $ownerId = $user->role === UserRole::OWNER ? $user->id : null;

        return ApiResponse::success($this->service->summary($ownerId, $data['days'] ?? 30));
    }

    public function audit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['sometimes', 'integer', 'min:1'],
            'action' => ['sometimes', 'string', 'max:150'],
            'auditable_type' => ['sometimes', 'string', 'max:100'],
            'auditable_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = AuditLog::query();
        foreach (['user_id', 'action', 'auditable_type', 'auditable_id'] as $field) {
            if (isset($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }

        $page = $query->latest('id')->paginate($data['per_page'] ?? 15);

        return ApiResponse::success(PaginatedResponse::data($page));
    }

    public function payments(Request $request): JsonResponse
    {
        $data = $request->validate([
            'booking_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', 'in:pending,processing,succeeded,failed,cancelled'],
            'transaction_type' => ['sometimes', 'in:payment,refund'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = Payment::query();
        foreach (['booking_id', 'status', 'transaction_type'] as $field) {
            if (isset($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }

        $page = $query->latest('id')->paginate($data['per_page'] ?? 15);

        return ApiResponse::success(PaginatedResponse::data($page));
    }
}
