<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\Auth\AuthOtpNotification;
use App\Notifications\Auth\EmailVerificationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthenticationFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        config(['otp.hash_key' => str_repeat('ab', 32), 'mail.default' => 'array']);
        Notification::fake();
    }

    public function test_registration_verification_login_and_logout(): void
    {
        $payload = [
            'full_name' => 'Pending Name', 'email' => 'flow@example.test',
            'password' => 'Original-test-password', 'password_confirmation' => 'Original-test-password',
            'role' => 'seeker',
            'phone' => '0791234567',
        ];
        $this->postJson('/api/v1/auth/register', $payload)->assertStatus(202);
        $user = User::where('email', $payload['email'])->firstOrFail();
        $this->assertNull($user->password);
        $this->assertNull($user->phone);
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email, 'password' => $payload['password'],
        ])->assertUnauthorized();

        $code = $this->otp($user, EmailVerificationNotification::class);
        $final = array_replace($payload, [
            'full_name' => 'Verified Name', 'role' => 'owner',
            'phone' => '0781234567',
            'password' => 'Verified-test-password', 'password_confirmation' => 'Verified-test-password',
        ]);
        $this->postJson('/api/v1/auth/verify-email', $final + ['code' => $this->wrong($code)])->assertStatus(422);
        $this->assertNull($user->refresh()->email_verified_at);
        $this->assertNull($user->phone);
        $this->assertDatabaseHas('auth_tokens', ['user_id' => $user->id, 'attempts' => 1]);
        $this->postJson('/api/v1/auth/verify-email', $final + ['code' => $code])->assertOk();
        $this->postJson('/api/v1/auth/verify-email', $final + ['code' => $code])->assertStatus(422);
        $user->refresh();
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(UserRole::OWNER, $user->role);
        $this->assertSame('+962781234567', $user->phone);
        $this->assertTrue(Hash::check($final['password'], $user->password));

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email, 'password' => $final['password'],
        ])->assertOk()->assertJsonPath('data.user.role', 'owner');
        $token = $response->json('data.access_token');
        $this->assertIsString($token);
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/user')->assertOk();
        Auth::forgetGuards();
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        Auth::forgetGuards();
        $this->getJson('/api/v1/user')->assertUnauthorized();
    }

    public function test_seeker_phone_is_required_and_saved_after_email_verification(): void
    {
        $payload = [
            'full_name' => 'Seeker Test',
            'email' => 'seeker@example.test',
            'password' => 'Secure-test-password',
            'role' => 'seeker',
            'phone' => '+962791234567',
        ];
        $this->postJson('/api/v1/auth/register', $payload)->assertStatus(202);
        $user = User::where('email', $payload['email'])->firstOrFail();
        $this->assertNull($user->phone);
        $code = $this->otp($user, EmailVerificationNotification::class);

        $this->postJson('/api/v1/auth/verify-email', array_replace($payload, [
            'phone' => '', 'code' => $code,
        ]))->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->postJson('/api/v1/auth/verify-email', $payload + ['code' => $code])->assertOk();
        $this->assertSame('+962791234567', $user->refresh()->phone);
    }

    public function test_resend_otp_replaces_code_after_cooldown(): void
    {
        $email = 'resend@example.test';
        $this->postJson('/api/v1/auth/register', [
            'full_name' => 'Resend User', 'email' => $email, 'role' => 'seeker',
            'phone' => '0791234567',
            'password' => 'Resend-test-password', 'password_confirmation' => 'Resend-test-password',
        ])->assertStatus(202);
        $user = User::where('email', $email)->firstOrFail();
        $old = $this->otp($user, EmailVerificationNotification::class);
        $this->postJson('/api/v1/auth/resend-otp', ['email' => $email])->assertStatus(202);
        Notification::assertSentToTimes($user, EmailVerificationNotification::class, 1);
        $this->travel(60)->seconds();
        $this->postJson('/api/v1/auth/resend-otp', ['email' => $email])->assertStatus(202);
        Notification::assertSentToTimes($user, EmailVerificationNotification::class, 2);
        $this->assertNotSame($old, $this->otp($user, EmailVerificationNotification::class));
    }

    public function test_password_reset_revokes_existing_tokens(): void
    {
        $user = User::factory()->create(['password' => Hash::make('Original-reset-password')]);
        $user->createToken('old-token');
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertStatus(202);
        $code = $this->otp($user, AuthOtpNotification::class);
        $payload = [
            'email' => $user->email, 'password' => 'Updated-reset-password',
            'password_confirmation' => 'Updated-reset-password',
        ];
        $this->postJson('/api/v1/auth/reset-password', $payload + ['code' => $this->wrong($code)])->assertStatus(422);
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->postJson('/api/v1/auth/reset-password', $payload + ['code' => $code])->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertTrue(Hash::check($payload['password'], $user->refresh()->password));
        $this->postJson('/api/v1/auth/reset-password', $payload + ['code' => $code])->assertStatus(422);
    }

    public function test_admin_requires_otp_and_seeker_cannot_access_admin_route(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN, 'password' => Hash::make('Admin-test-password')]);
        $credentials = ['email' => $admin->email, 'password' => 'Admin-test-password'];
        $this->postJson('/api/v1/auth/login', $credentials)->assertUnauthorized();
        $this->postJson('/api/v1/admin/auth/login', $credentials)->assertStatus(202);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $code = $this->otp($admin, AuthOtpNotification::class);
        $response = $this->postJson('/api/v1/admin/auth/verify-otp', $credentials + ['code' => $code])
            ->assertOk()->assertJsonPath('data.user.role', 'admin');
        $this->postJson('/api/v1/admin/auth/verify-otp', $credentials + ['code' => $code])->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($response->json('data.access_token'))->getJson('/api/v1/admin/me')->assertOk();
        $seeker = User::factory()->create();
        Auth::forgetGuards();
        $this->withToken($seeker->createToken('seeker')->plainTextToken)->getJson('/api/v1/admin/me')->assertForbidden();
    }

    public function test_unverified_and_suspended_accounts_cannot_use_protected_routes(): void
    {
        $unverified = User::factory()->unverified()->create();
        $this->withToken($unverified->createToken('test')->plainTextToken)->getJson('/api/v1/user')->assertForbidden();
        $suspended = User::factory()->create(['status' => UserStatus::SUSPENDED]);
        Auth::forgetGuards();
        $this->withToken($suspended->createToken('test')->plainTextToken)->getJson('/api/v1/user')->assertForbidden();
    }

    private function otp(User $user, string $notificationClass): string
    {
        $notification = Notification::sent($user, $notificationClass)->last();
        $this->assertNotNull($notification);
        $lines = implode("\n", $notification->toMail($user)->introLines);
        $this->assertSame(1, preg_match('/^[0-9]{6}$/m', $lines, $matches));

        return $matches[0];
    }

    private function wrong(string $code): string
    {
        return $code === '000000' ? '111111' : '000000';
    }
}
