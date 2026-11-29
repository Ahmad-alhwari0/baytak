<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Services\Auth\AuthService;
use App\Services\Auth\GoogleAuthService;
use App\Support\ApiResponse;
use App\Support\PasswordRules;
use App\Support\PhoneNumber;
use Exception;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use UnexpectedValueException;

class GoogleAuthController extends Controller
{
    public function __construct(
        private readonly GoogleAuthService $googleAuthService,
        private readonly AuthService $authService
    ) {}

    public function redirect(Request $request): RedirectResponse
    {
        $request->session()->forget('google.identity');
        $request->session()->put('google.web', $request->boolean('ui'));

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

        return redirect()->route(
            $request->session()->pull('google.web', false) ? 'ui.google' : 'google.session'
        )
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
                'action' => $this->authService->googleAccountAction($identity['google_id'], $identity['email']),
                'requires_otp' => !($identity['email_authoritative'] ?? false),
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
            'phone' => ['bail', 'required', 'string', 'regex:/\A(?:\+962|0)7[0-9]{8}\z/'],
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
        if ($this->authService->googleAccountAction($identity['google_id'], $identity['email']) !== 'register') {
            return ApiResponse::error('Google authentication could not be completed.', 422);
        }

        $data['phone'] = PhoneNumber::normalizeAndCheck($data['phone']);

        if (($identity['email_authoritative'] ?? false) === true) {
            $result = $this->authService->completeGoogleRegistration(
                $identity['google_id'],
                $identity['full_name'],
                $identity['email'],
                $role,
                null,
                $data['phone'],
                requiresOtp: false
            );

            return $this->tokenResponse($result, $request);
        }

        // An external email associated with Google still needs Baytak's email OTP.
        $this->authService->beginRegistration(
            $identity['full_name'],
            $identity['email'],
            $role
        );

        $request->session()->put('google.identity.role', $role->value);
        $request->session()->put('google.identity.phone', $data['phone']);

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
        ], true) || !isset($identity['phone'])) {
            return ApiResponse::error(
                message: 'Select a registration role and enter a phone number first.',
                status: 422
            );
        }

        $result = $this->authService->completeGoogleRegistration(
            $identity['google_id'],
            $identity['full_name'],
            $identity['email'],
            $role,
            $data['code'],
            $identity['phone']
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
            'password' => PasswordRules::existingPassword(),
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

        return ApiResponse::authenticated($result, $request);
    }
}
