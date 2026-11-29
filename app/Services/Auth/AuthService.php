<?php

namespace App\Services\Auth;

use App\Enums\AuthTokenPurpose;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\Auth\AuthOtpNotification;
use App\Notifications\Auth\EmailVerificationNotification;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Sanctum\NewAccessToken;
use SensitiveParameter;

class AuthService
{
    public function __construct(private readonly AuthTokenService $authTokenService) {}

    public function beginRegistration(string $fullName, string $email, UserRole $role): bool
    {
        $this->assertPublicRole($role);

        return DB::transaction(function () use ($fullName, $email, $role): bool {
            $user = $this->findUserForUpdate($email);

            if ($user === null) {
                $user = new User();
                $user->full_name = $fullName;
                $user->email = Str::lower(trim($email));
                $user->password = null;
                $user->role = $role;
                $user->status = UserStatus::ACTIVE;
                $user->email_verified_at = null;

                try {
                    $user->save();
                } catch (UniqueConstraintViolationException $exception) {
                    $user = $this->findUserForUpdate($email);
                    if ($user === null) {
                        throw $exception;
                    }
                }
            }

            return $this->isPending($user) && $this->issueOtp($user, AuthTokenPurpose::EMAIL_VERIFICATION);
        }, attempts: 3);
    }

    public function resendVerification(string $email): bool
    {
        return DB::transaction(function () use ($email): bool {
            $user = $this->findUserForUpdate($email);

            return $this->isPending($user) && $this->issueOtp($user, AuthTokenPurpose::EMAIL_VERIFICATION);
        }, attempts: 3);
    }

    public function completeRegistration(
        string $fullName,
        string $email,
        UserRole $role,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $code,
        string $phone
    ): bool {
        $this->assertPublicRole($role);

        return DB::transaction(function () use ($fullName, $email, $role, $password, $code, $phone): bool {
            $user = $this->findUserForUpdate($email);

            if (
                !$this->isPending($user)
                || !$this->authTokenService->verifyAndConsume($user, AuthTokenPurpose::EMAIL_VERIFICATION, $code)
            ) {
                // Returning false commits any failed-OTP attempt counter.
                return false;
            }

            // Only the person proving email ownership chooses the final credentials.
            $user->full_name = $fullName;
            $user->role = $role;
            $user->phone = PhoneNumber::normalizeAndCheck($phone, $user->id);
            $user->password = Hash::make($password);
            $user->email_verified_at = now();
            PhoneNumber::save($user);
            $user->tokens()->delete();

            return true;
        }, attempts: 3);
    }

    /** @return array{user: User, token: NewAccessToken}|null */
    public function login(string $email, #[SensitiveParameter] string $password): ?array
    {
        return DB::transaction(function () use ($email, $password): ?array {
            $user = $this->findUserForUpdate($email);
            $matches = $this->passwordMatches($user, $password);

            if (!$matches || !$user?->isActiveAndVerified() || $user->role === UserRole::ADMIN) {
                return null;
            }

            return $this->issueAccessToken($user);
        }, attempts: 3);
    }

    public function beginAdminLogin(string $email, #[SensitiveParameter] string $password): bool
    {
        return DB::transaction(function () use ($email, $password): bool {
            $user = $this->findUserForUpdate($email);
            $matches = $this->passwordMatches($user, $password);

            return $matches && $user?->isActiveAndVerified() && $user->role === UserRole::ADMIN
                && $this->issueOtp($user, AuthTokenPurpose::ADMIN_LOGIN);
        }, attempts: 3);
    }

    /** @return array{user: User, token: NewAccessToken}|null */
    public function completeAdminLogin(
        string $email,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $code
    ): ?array {
        return DB::transaction(function () use ($email, $password, $code): ?array {
            $user = $this->findUserForUpdate($email);
            $matches = $this->passwordMatches($user, $password);

            if (
                !$matches || !$user?->isActiveAndVerified() || $user->role !== UserRole::ADMIN
                || !$this->authTokenService->verifyAndConsume($user, AuthTokenPurpose::ADMIN_LOGIN, $code)
            ) {
                return null;
            }

            return $this->issueAccessToken($user);
        }, attempts: 3);
    }

    public function forgotPassword(string $email): bool
    {
        return DB::transaction(function () use ($email): bool {
            $user = $this->findUserForUpdate($email);

            return $user?->isActiveAndVerified() && $user->password !== null
                && $this->issueOtp($user, AuthTokenPurpose::PASSWORD_RESET);
        }, attempts: 3);
    }

    public function resetPassword(
        string $email,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] string $code
    ): bool {
        return DB::transaction(function () use ($email, $password, $code): bool {
            $user = $this->findUserForUpdate($email);

            if (
                !$user?->isActiveAndVerified() || $user->password === null
                || !$this->authTokenService->verifyAndConsume($user, AuthTokenPurpose::PASSWORD_RESET, $code)
            ) {
                return false;
            }

            $user->password = Hash::make($password);
            $user->save();
            $user->tokens()->delete();
            // A previously requested admin login code cannot survive a password reset.
            $user->authTokens()->where('purpose', AuthTokenPurpose::ADMIN_LOGIN->value)
                ->whereNull('consumed_at')->update(['consumed_at' => now()]);

            return true;
        }, attempts: 3);
    }

    public function googleAccountAction(string $googleId, string $email): string
    {
        $user = User::withTrashed()->where('email', $email)->first();
        if ($this->isVerifiedMarketplaceUser($user) && $user->google_id === $googleId) {
            return 'login';
        }
        if ($this->googleIdExists($googleId)) {
            return 'unavailable';
        }
        if ($user === null || $this->isPending($user)) {
            return 'register';
        }
        return $this->isVerifiedMarketplaceUser($user) && $user->google_id === null && $user->password !== null
            ? 'link' : 'unavailable';
    }

    /** @return array{user: User, token: NewAccessToken}|null */
    public function loginWithGoogle(string $googleId, string $email): ?array
    {
        return DB::transaction(function () use ($googleId, $email): ?array {
            $user = $this->findUserForUpdate($email);

            if (
                !$this->isVerifiedMarketplaceUser($user)
                || $user->google_id !== $googleId
            ) {
                return null;
            }

            return $this->issueAccessToken($user);
        }, attempts: 3);
    }

    /** @return array{user: User, token: NewAccessToken}|null */
    public function completeGoogleRegistration(
        string $googleId,
        string $fullName,
        string $email,
        UserRole $role,
        #[SensitiveParameter] ?string $code,
        string $phone,
        bool $requiresOtp = true
    ): ?array {
        $this->assertPublicRole($role);

        try {
            return DB::transaction(function () use (
                $googleId,
                $fullName,
                $email,
                $role,
                $code,
                $phone,
                $requiresOtp
            ): ?array {
                $user = $this->findUserForUpdate($email);

                // Never replace an existing verified, suspended or deleted account.
                if ($user !== null && !$this->isPending($user)) {
                    return null;
                }

                if ($this->googleIdExists($googleId)) {
                    return null;
                }

                if ($requiresOtp) {
                    if (!$this->isPending($user) || $code === null) {
                        return null;
                    }
                    if (!$this->authTokenService->verifyAndConsume(
                        $user, AuthTokenPurpose::EMAIL_VERIFICATION, $code
                    )) {
                        return null;
                    }
                }

                if ($user === null) {
                    $user = new User();
                    $user->email = Str::lower(trim($email));
                    $user->status = UserStatus::ACTIVE;
                }

                $user->google_id = $googleId;
                $user->full_name = $fullName;
                $user->role = $role;
                $user->phone = PhoneNumber::normalizeAndCheck($phone, $user->id);
                $user->password = null;
                $user->email_verified_at = now();

                PhoneNumber::save($user);
                $user->tokens()->delete();
                // A code issued for an unfinished email registration is no longer valid.
                $user->authTokens()->where('purpose', AuthTokenPurpose::EMAIL_VERIFICATION->value)
                    ->whereNull('consumed_at')->update(['consumed_at' => now()]);

                return $this->issueAccessToken($user);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /** @return array{user: User, token: NewAccessToken}|null */
    public function linkGoogleAccount(
        string $googleId,
        string $email,
        #[SensitiveParameter] string $password
    ): ?array {
        try {
            return DB::transaction(function () use (
                $googleId,
                $email,
                $password
            ): ?array {
                $user = $this->findUserForUpdate($email);

                $matches = $this->passwordMatches($user, $password);

                if (
                    !$matches
                    || !$this->isVerifiedMarketplaceUser($user)
                    || $user->google_id !== null
                ) {
                    return null;
                }

                if ($this->googleIdExists($googleId)) {
                    return null;
                }

                $user->google_id = $googleId;
                $user->save();

                return $this->issueAccessToken($user);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    private function findUserForUpdate(string $email): ?User
    {
        return User::query()->withTrashed()->where('email', Str::lower(trim($email)))
            ->lockForUpdate()->first();
    }

    private function assertPublicRole(UserRole $role): void
    {
        if (!in_array($role, [UserRole::SEEKER, UserRole::OWNER], true)) {
            throw new InvalidArgumentException('Unsupported registration role.');
        }
    }

    private function isPending(?User $user): bool
    {
        return $user?->isActive()
            && $user->email_verified_at === null && $user->google_id === null
            && in_array($user->role, [UserRole::SEEKER, UserRole::OWNER], true);
    }

    private function isVerifiedMarketplaceUser(?User $user): bool
    {
        return $user?->isActiveAndVerified()
            && in_array($user->role, [UserRole::SEEKER, UserRole::OWNER], true);
    }

    private function googleIdExists(string $googleId): bool
    {
        return User::withTrashed()->where('google_id', $googleId)->exists();
    }

    private function passwordMatches(?User $user, #[SensitiveParameter] string $password): bool
    {
        if ($user === null || $user->password === null) {
            // Spend approximately one password-hashing operation for missing accounts too.
            Hash::make($password);
            return false;
        }

        return Hash::check($password, $user->password);
    }

    private function issueOtp(User $user, AuthTokenPurpose $purpose): bool
    {
        $code = $this->authTokenService->issue($user, $purpose);
        if ($code === null) {
            return false;
        }

        $token = $user->authTokens()->where('purpose', $purpose->value)->firstOrFail();
        $expiresAt = $token->expires_at->toImmutable();

        $notification = $purpose === AuthTokenPurpose::EMAIL_VERIFICATION
            ? new EmailVerificationNotification($code, $user->email, $token->token_hash, $expiresAt)
            : new AuthOtpNotification($code, $user->email, $token->token_hash, $expiresAt, $purpose);

        $user->notify($notification);

        return true;
    }

    /** @return array{user: User, token: NewAccessToken} */
    private function issueAccessToken(User $user): array
    {
        $admin = $user->role === UserRole::ADMIN;
        $expiresAt = $admin ? now()->addHours(8) : now()->addDays(7);

        return [
            'user' => $user,
            'token' => $user->createToken($admin ? 'baytak-admin' : 'baytak-api', ['*'], $expiresAt),
        ];
    }
}
