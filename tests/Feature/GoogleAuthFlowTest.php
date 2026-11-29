<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\Auth\EmailVerificationNotification;
use App\Services\Auth\GoogleAuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GoogleAuthFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['otp.hash_key' => str_repeat('ab', 32), 'mail.default' => 'array']);
        Notification::fake();
    }

    public function test_google_callback_saves_identity_and_redirects(): void
    {
        // Mock only Google's external response; keep the real local session flow.
        $identity = $this->identity();
        unset($identity['expires_at']);
        $this->mock(GoogleAuthService::class, function ($mock) use ($identity) {
            $mock->shouldReceive('identity')->once()->andReturn($identity);
        });

        $this->get('/auth/google/callback')
            ->assertRedirect(route('google.session'))
            ->assertSessionHas('google.identity.google_id', $identity['google_id']);
    }

    public function test_google_registration_requires_otp_then_allows_login(): void
    {
        $identity = $this->identity();
        $this->withSession(['google.identity' => $identity])
            ->postJson('/auth/google/register', ['role' => 'seeker'])
            ->assertStatus(202);

        $user = User::where('email', $identity['email'])->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->google_id);

        $notification = Notification::sent($user, EmailVerificationNotification::class)->last();
        $this->assertNotNull($notification);
        $lines = implode("\n", $notification->toMail($user)->introLines);
        $this->assertSame(1, preg_match('/^[0-9]{6}$/m', $lines, $matches));

        $this->postJson('/auth/google/verify', ['code' => $matches[0]])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonStructure(['data' => ['access_token', 'token_type', 'expires_at', 'user']])
            ->assertSessionMissing('google.identity');

        $user->refresh();
        $this->assertSame($identity['google_id'], $user->google_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->password);

        $this->withSession(['google.identity' => $identity])
            ->postJson('/auth/google/login')
            ->assertOk()->assertJsonPath('data.user.id', $user->id);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_link_requires_current_password_and_keeps_existing_account(): void
    {
        $identity = $this->identity();
        $password = 'Test-account-password';
        $user = User::factory()->create([
            'email' => $identity['email'],
            'password' => Hash::make($password),
            'role' => UserRole::OWNER,
        ]);
        $originalHash = $user->password;

        $this->withSession(['google.identity' => $identity])
            ->postJson('/auth/google/link', ['password' => 'Wrong-account-password'])
            ->assertStatus(422);
        $this->assertNull($user->refresh()->google_id);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->postJson('/auth/google/link', ['password' => $password])
            ->assertOk()->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.role', 'owner')
            ->assertSessionMissing('google.identity');
        $this->assertSame($identity['google_id'], $user->refresh()->google_id);
        $this->assertSame($originalHash, $user->password);
        $this->assertDatabaseCount('users', 1);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => $password])
            ->assertOk()->assertJsonPath('data.user.id', $user->id);
    }

    public function test_google_login_rejects_missing_or_expired_session(): void
    {
        $this->postJson('/auth/google/login')->assertUnauthorized();
        $identity = $this->identity();
        $identity['expires_at'] = now()->subSecond()->timestamp;
        $this->withSession(['google.identity' => $identity])
            ->postJson('/auth/google/login')->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_google_cannot_link_an_admin(): void
    {
        $identity = $this->identity();
        $password = 'Test-admin-password';
        $admin = User::factory()->create([
            'email' => $identity['email'],
            'role' => UserRole::ADMIN,
            'password' => Hash::make($password),
        ]);

        $this->withSession(['google.identity' => $identity])
            ->postJson('/auth/google/link', ['password' => $password])
            ->assertStatus(422);
        $this->assertNull($admin->refresh()->google_id);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_google_session_automatically_selects_the_correct_account_action(): void
    {
        $identity = $this->identity();
        $this->withSession(['google.identity' => [...$identity, 'requested_role' => 'owner']])
            ->getJson('/auth/google/session')->assertOk()
            ->assertJsonPath('data.action', 'register')->assertJsonPath('data.requested_role', 'owner');
        $user = User::factory()->create(['email' => $identity['email'], 'role' => UserRole::OWNER]);
        $this->getJson('/auth/google/session')->assertOk()->assertJsonPath('data.action', 'link');
        $user->google_id = $identity['google_id'];
        $user->save();
        $this->getJson('/auth/google/session')->assertOk()->assertJsonPath('data.action', 'login');
        $user->role = UserRole::ADMIN;
        $user->save();
        $this->getJson('/auth/google/session')->assertOk()->assertJsonPath('data.action', 'unavailable');
    }

    private function identity(): array
    {
        return [
            'google_id' => '123456789012345678901',
            'email' => 'google@example.test',
            'full_name' => 'Google Test User',
            'expires_at' => now()->addMinutes(10)->timestamp,
        ];
    }
}
