<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Auth\GoogleAuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use UnexpectedValueException;
use Exception;
use App\Enums\UserRole;
use App\Http\Resources\UserResource;
use App\Services\Auth\AuthService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class GoogleAuthController extends Controller
{
    public function __construct(
        private readonly GoogleAuthService $googleAuthService,
        private readonly AuthService $authService
    ) {}

    public function redirect(Request $request): RedirectResponse
    {
        $request->session()->forget('google.identity');

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): JsonResponse|RedirectResponse
    {
        try {
            $identity = $this->googleAuthService->identity();
        } catch (InvalidStateException) {
            return ApiResponse::error(
                message: 'Invalid OAuth session. Please try again.',
                status: 400
            );
        } catch (UnexpectedValueException) {
            return ApiResponse::error(
                message: 'Google identity could not be verified.',
                status: 403
            );
        } catch (Exception) {
            return ApiResponse::error(
                message: 'Google authentication failed.',
                status: 502
            );
        }

        $request->session()->regenerate(true);

        $request->session()->put('google.identity', [
            ...$identity,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        return redirect()->route('google.session')
            ->withHeaders([
                'Cache-Control' => 'no-store',
                'Referrer-Policy' => 'no-referrer',
            ]);
    }
    public function session(Request $request): JsonResponse
    {
        $identity = $this->pendingIdentity($request);

        return ApiResponse::success(
            data: [
                'google_identity_verified' => true,
                'full_name' => $identity['full_name'],
                'email' => $identity['email'],
            ]
        )->withHeaders([
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
    public function register(Request $request): JsonResponse
    {
        $identity = $this->pendingIdentity($request);

        $data = $request->validate([
            'role' => [
                'required',
                'string',
                Rule::enum(UserRole::class)->only([
                    UserRole::SEEKER,
                    UserRole::OWNER,
                ]),
            ],
        ]);

        $role = UserRole::from($data['role']);

        $this->authService->beginRegistration(
            $identity['full_name'],
            $identity['email'],
            $role
        );

        $request->session()->put(
            'google.identity.role',
            $role->value
        );

        return ApiResponse::success(
            message: 'If registration can proceed, a verification code will be sent.',
            status: 202
        );
    }
    public function verify(Request $request): JsonResponse
    {
        $identity = $this->pendingIdentity($request);

        $data = $request->validate([
            'code' => [
                'required',
                'string',
                'regex:/\A[0-9]{6}\z/',
            ],
        ]);

        $role = UserRole::tryFrom($identity['role'] ?? '');

        if (!in_array($role, [
            UserRole::SEEKER,
            UserRole::OWNER,
        ], true)) {
            return ApiResponse::error(
                message: 'Select a registration role first.',
                status: 422
            );
        }

        $result = $this->authService->completeGoogleRegistration(
            $identity['google_id'],
            $identity['full_name'],
            $identity['email'],
            $role,
            $data['code']
        );

        return $this->tokenResponse($result, $request);
    }
    public function login(Request $request): JsonResponse
    {
        $identity = $this->pendingIdentity($request);

        $result = $this->authService->loginWithGoogle(
            $identity['google_id'],
            $identity['email']
        );

        return $this->tokenResponse($result, $request);
    }

    public function link(Request $request): JsonResponse
    {
        $identity = $this->pendingIdentity($request);

        $data = $request->validate([
            'password' => [
                'bail',
                'required',
                'string',
                'max:72',
                function ($attribute, $value, $fail) {
                    if (
                        strlen($value) > 72
                        || str_contains($value, "\0")
                    ) {
                        $fail('Invalid password format.');
                    }
                },
            ],
        ]);

        $result = $this->authService->linkGoogleAccount(
            $identity['google_id'],
            $identity['email'],
            $data['password']
        );

        return $this->tokenResponse($result, $request);
    }
    private function pendingIdentity(Request $request): array
    {
        $identity = $request->session()->get('google.identity');

        if (
            !is_array($identity)
            || ($identity['expires_at'] ?? 0) <= now()->timestamp
        ) {
            $request->session()->forget('google.identity');

            throw new HttpResponseException(
                ApiResponse::error(
                    message: 'Google session expired. Please sign in again.',
                    status: 401
                )
            );
        }

        return $identity;
    }

    private function tokenResponse(
        ?array $result,
        Request $request
    ): JsonResponse {
        if ($result === null) {
            return ApiResponse::error(
                message: 'Google authentication could not be completed.',
                status: 422
            );
        }

        $request->session()->forget('google.identity');
        $request->session()->regenerate(true);

        return ApiResponse::success(
            data: [
                'access_token' => $result['token']->plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => $result['token']
                    ->accessToken->expires_at?->toISOString(),
                'user' => UserResource::make(
                    $result['user']
                )->resolve($request),
            ],
            message: 'Logged in successfully.'
        )->withHeaders([
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
        ]);
    }
}
