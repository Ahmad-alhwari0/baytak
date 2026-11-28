<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AdminVerifyRequest;
use App\Http\Requests\Auth\CompleteRegistrationRequest;
use App\Http\Requests\Auth\EmailRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\AuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function __construct(private readonly AuthService $authService)
    {
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->authService->beginRegistration($data['full_name'], $data['email'], UserRole::from($data['role']));

        return ApiResponse::success(message: 'If registration can proceed, a verification code will be sent.', status: 202);
    }

    public function resendVerification(EmailRequest $request): JsonResponse
    {
        $this->authService->resendVerification($request->validated('email'));

        return ApiResponse::success(message: 'If registration can proceed, a verification code will be sent.', status: 202);
    }

    public function verifyEmail(CompleteRegistrationRequest $request): JsonResponse
    {
        $data = $request->validated();
        $verified = $this->authService->completeRegistration(
            $data['full_name'], $data['email'], UserRole::from($data['role']), $data['password'], $data['code']
        );

        return $verified
            ? ApiResponse::success(message: 'Email verified. You can now log in.')
            : ApiResponse::error(message: 'Invalid or expired verification code.', status: 422);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $result = $this->authService->login($data['email'], $data['password']);

        return $this->tokenResponse($result, $request);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        if (!$token instanceof PersonalAccessToken) {
            return ApiResponse::error(message: 'Bearer token required.', status: 401);
        }
        $token->delete();

        return ApiResponse::success(message: 'Logged out successfully.');
    }

    public function forgotPassword(EmailRequest $request): JsonResponse
    {
        $this->authService->forgotPassword($request->validated('email'));

        return ApiResponse::success(message: 'If password reset can proceed, a verification code will be sent.', status: 202);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $data = $request->validated();
        $reset = $this->authService->resetPassword($data['email'], $data['password'], $data['code']);

        return $reset
            ? ApiResponse::success(message: 'Password reset successfully.')
            : ApiResponse::error(message: 'Invalid or expired verification code.', status: 422);
    }

    public function adminLogin(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->authService->beginAdminLogin($data['email'], $data['password']);

        return ApiResponse::success(message: 'If admin login can proceed, a verification code will be sent.', status: 202);
    }

    public function adminVerify(AdminVerifyRequest $request): JsonResponse
    {
        $data = $request->validated();
        $result = $this->authService->completeAdminLogin($data['email'], $data['password'], $data['code']);

        return $this->tokenResponse($result, $request);
    }

    private function tokenResponse(?array $result, Request $request): JsonResponse
    {
        if ($result === null) {
            return ApiResponse::error(message: 'Invalid credentials or verification code.', status: 401);
        }

        return ApiResponse::success(data: [
            'access_token' => $result['token']->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $result['token']->accessToken->expires_at?->toISOString(),
            'user' => UserResource::make($result['user'])->resolve($request),
        ], message: 'Logged in successfully.')->withHeaders([
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
        ]);
    }
}
