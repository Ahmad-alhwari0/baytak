<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Services\Auth\AuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService
    ) {
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $this->authService->beginRegistration(
            fullName: $data['full_name'],
            email: $data['email'],
            role: UserRole::from($data['role'])
        );

        return ApiResponse::success(
            message: 'If registration can proceed, a verification code will be sent.',
            status: 202
        );
    }
}