<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\Auth\EmailVerificationNotification;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UniquePhoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['otp.hash_key' => str_repeat('ab', 32), 'mail.default' => 'array']);
        Notification::fake();
    }

    public function test_registration_rejects_a_used_number_before_sending_otp(): void
    {
        User::factory()->create(['role' => UserRole::SEEKER, 'phone' => '+962791234567']);

        foreach (['0791234567', '+962791234567'] as $phone) {
            $this->postJson('/api/v1/auth/register', $this->registration(['phone' => $phone]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('phone')
                ->assertJsonPath('errors.phone.0', PhoneNumber::UNAVAILABLE);
        }

        Notification::assertNothingSent();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_suspended_and_soft_deleted_accounts_keep_their_numbers(): void
    {
        $user = User::factory()->create([
            'phone' => '+962791234567', 'status' => UserStatus::SUSPENDED,
        ]);
        $this->postJson('/api/v1/auth/register', $this->registration())
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
        $user->delete();
        $this->postJson('/api/v1/auth/register', $this->registration())
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
        Notification::assertNothingSent();
    }

    public function test_number_is_not_reserved_until_email_verification_and_is_rechecked(): void
    {
        $payload = $this->registration();
        $this->postJson('/api/v1/auth/register', $payload)->assertStatus(202);
        $pending = User::where('email', $payload['email'])->firstOrFail();
        $this->assertNull($pending->phone);
        $code = $this->otp($pending);

        // Another registration completes first and takes the number.
        User::factory()->create(['phone' => '+962791234567']);
        $this->postJson('/api/v1/auth/verify-email', $payload + ['code' => $code])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->assertNull($pending->refresh()->phone);
        $this->assertNull($pending->email_verified_at);
        $this->assertNull($pending->authTokens()->firstOrFail()->consumed_at);

        // The user can correct the phone without losing the valid email code.
        $payload['phone'] = '0781234567';
        $this->postJson('/api/v1/auth/verify-email', $payload + ['code' => $code])->assertOk();
        $this->assertSame('+962781234567', $pending->refresh()->phone);
    }

    public function test_both_google_registration_paths_reject_a_used_number(): void
    {
        User::factory()->create(['phone' => '+962791234567']);
        foreach ([true, false] as $authoritative) {
            $this->withSession(['google.identity' => $this->googleIdentity($authoritative)])
                ->postJson('/auth/google/register', ['role' => 'seeker', 'phone' => '0791234567'])
                ->assertUnprocessable()->assertJsonValidationErrors('phone');
        }
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        Notification::assertNothingSent();
    }

    public function test_google_email_otp_rechecks_phone_availability(): void
    {
        $identity = $this->googleIdentity(false);
        $this->withSession(['google.identity' => $identity])
            ->postJson('/auth/google/register', ['role' => 'owner', 'phone' => '0791234567'])
            ->assertStatus(202);
        $pending = User::where('email', $identity['email'])->firstOrFail();
        $code = $this->otp($pending);
        $this->assertNull($pending->phone);

        User::factory()->create(['phone' => '+962791234567']);
        $this->postJson('/auth/google/verify', ['code' => $code])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->assertNull($pending->refresh()->email_verified_at);
        $this->assertNull($pending->phone);
        $this->assertNull($pending->authTokens()->firstOrFail()->consumed_at);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->postJson('/auth/google/register', ['role' => 'owner', 'phone' => '0781234567'])
            ->assertStatus(202);
        $this->postJson('/auth/google/verify', ['code' => $code])->assertOk();
        $this->assertSame('+962781234567', $pending->refresh()->phone);
    }

    public function test_profile_can_keep_or_change_its_own_number_but_not_take_another(): void
    {
        User::factory()->create(['phone' => '+962791234567']);
        $user = User::factory()->create(['phone' => '+962781234567']);
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/user/profile', ['full_name' => $user->full_name, 'phone' => '0791234567'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->assertSame('+962781234567', $user->refresh()->phone);
        $this->patchJson('/api/v1/user/profile', ['full_name' => $user->full_name, 'phone' => '0781234567'])
            ->assertOk()->assertJsonPath('data.phone', '+962781234567');
        $this->patchJson('/api/v1/user/profile', ['full_name' => $user->full_name, 'phone' => '0771234567'])
            ->assertOk()->assertJsonPath('data.phone', '+962771234567');
    }

    public function test_owner_phone_endpoint_also_enforces_uniqueness(): void
    {
        User::factory()->create(['phone' => '+962791234567']);
        $owner = User::factory()->create(['role' => UserRole::OWNER]);
        Sanctum::actingAs($owner);
        $this->patchJson('/api/v1/owner/profile/phone', ['phone' => '0791234567'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->assertNull($owner->refresh()->phone);
        $this->patchJson('/api/v1/owner/profile/phone', ['phone' => '0781234567'])
            ->assertOk()->assertJsonPath('data.phone', '+962781234567');
        $this->patchJson('/api/v1/owner/profile/phone', ['phone' => '+962781234567'])
            ->assertOk()->assertJsonPath('data.phone', '+962781234567');
    }

    public function test_database_allows_null_phones_but_rejects_duplicate_numbers(): void
    {
        User::factory()->count(2)->create(['phone' => null]);
        $this->assertSame(2, User::whereNull('phone')->count());
        User::factory()->create(['phone' => '+962791234567']);

        $this->expectException(UniqueConstraintViolationException::class);
        User::factory()->create(['phone' => '+962791234567']);
    }

    public function test_database_phone_conflict_returns_a_validation_error(): void
    {
        User::factory()->create(['phone' => '+962791234567']);
        $user = User::factory()->create();
        $user->phone = '+962791234567';

        // Simulate the save after another request has taken the number.
        try {
            PhoneNumber::save($user);
            $this->fail('Expected a phone validation error.');
        } catch (ValidationException $exception) {
            $this->assertSame([PhoneNumber::UNAVAILABLE], $exception->errors()['phone']);
        }
        $this->assertNull($user->refresh()->phone);
    }

    private function registration(array $overrides = []): array
    {
        return array_replace([
            'full_name' => 'Test Owner',
            'email' => 'new@example.test',
            'password' => 'Secure-test-password',
            'role' => 'owner',
            'phone' => '0791234567',
        ], $overrides);
    }

    private function googleIdentity(bool $authoritative): array
    {
        return [
            'google_id' => '123456789012345678901',
            'email' => $authoritative ? 'test@gmail.com' : 'test@example.test',
            'full_name' => 'Google Test User',
            'email_authoritative' => $authoritative,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ];
    }

    private function otp(User $user): string
    {
        $notification = Notification::sent($user, EmailVerificationNotification::class)->last();
        $this->assertNotNull($notification);
        $lines = implode("\n", $notification->toMail($user)->introLines);
        $this->assertSame(1, preg_match('/^[0-9]{6}$/m', $lines, $matches));

        return $matches[0];
    }
}
