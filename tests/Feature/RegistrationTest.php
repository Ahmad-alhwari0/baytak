<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\Auth\EmailVerificationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_returns_generic_response(): void
    {
        Notification::fake();

        config(['otp.hash_key' => str_repeat('ab', 32)]);

        $expected = [
            'success' => true,
            'message' => 'If registration can proceed, a verification code will be sent.',
            'data' => null,
        ];

        $this->postJson('/api/v1/auth/register', $this->payload())
            ->assertStatus(202)
            ->assertExactJson($expected);

        $user = User::where('email', 'test@example.com')->firstOrFail();

        $this->assertNull($user->password);
        $this->assertNull($user->email_verified_at);

        Notification::assertSentTo(
            $user,
            EmailVerificationNotification::class
        );

        $existing = User::factory()->create();

        $this->postJson('/api/v1/auth/register', $this->payload([
            'email' => $existing->email,
        ]))
            ->assertStatus(202)
            ->assertExactJson($expected);

        Notification::assertCount(1);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_public_registration_rejects_admin_role(): void
    {
        $this->postJson('/api/v1/auth/register', $this->payload([
            'role' => 'admin',
        ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['role']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_is_rate_limited(): void
    {
        $this->freezeTime();

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/register', [])
                ->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/register', [])
            ->assertStatus(429)
            ->assertHeader('Retry-After');
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'full_name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'Secure-test-password123',
            'password_confirmation' => 'Secure-test-password123',
            'role' => 'seeker',
            'phone' => '0791234567',
        ], $overrides);
    }
}