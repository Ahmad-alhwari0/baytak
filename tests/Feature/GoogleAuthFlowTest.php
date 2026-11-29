<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\Auth\EmailVerificationNotification;
use App\Services\Auth\GoogleAuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use PHPUnit\Framework\Attributes\DataProvider;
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

    #[DataProvider('registrationRoles')]
    public function test_authoritative_google_email_registers_and_logs_in_without_otp(string $role): void
    {
        $identity = $this->identity();
        $identity['email'] = 'google.test@gmail.com';
        $identity['email_authoritative'] = true;

        $this->withSession(['google.identity' => $identity])
            ->getJson('/auth/google/session')->assertOk()
            ->assertJsonPath('data.action', 'register')
            ->assertJsonPath('data.requires_otp', false);

        $this->postJson('/auth/google/register', [
            'role' => $role,
            'phone' => '0791234567',
        ])->assertOk()
            ->assertJsonPath('data.user.role', $role)
            ->assertJsonPath('data.user.phone', '+962791234567')
            ->assertJsonStructure(['data' => ['access_token', 'user']])
            ->assertSessionMissing('google.identity');

        $user = User::where('email', $identity['email'])->firstOrFail();
        $this->assertSame($identity['google_id'], $user->google_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->password);
        $this->assertDatabaseCount('auth_tokens', 0);
        Notification::assertNothingSent();

        // The same registration session cannot be used a second time.
        $this->postJson('/auth/google/register', ['role' => $role, 'phone' => '0791234567'])
            ->assertUnauthorized();

        $this->withSession(['google.identity' => $identity])
            ->postJson('/auth/google/login')
            ->assertOk()->assertJsonPath('data.user.id', $user->id);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_google_registration_cannot_replace_an_existing_verified_or_suspended_account(): void
    {
        $identity = $this->identity();
        $identity['email_authoritative'] = true;
        $user = User::factory()->create(['email' => $identity['email'], 'role' => UserRole::SEEKER]);

        $this->withSession(['google.identity' => $identity])
            ->postJson('/auth/google/register', ['role' => 'owner', 'phone' => '0791234567'])
            ->assertStatus(422);

        $user->status = UserStatus::SUSPENDED;
        $user->save();
        $this->postJson('/auth/google/register', ['role' => 'owner', 'phone' => '0791234567'])
            ->assertStatus(422);

        $this->assertNull($user->refresh()->google_id);
        $this->assertSame(UserRole::SEEKER, $user->role);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_google_registration_cannot_use_admin_role_or_client_otp_override(): void
    {
        $identity = $this->identity();
        $this->withSession(['google.identity' => $identity])
            ->postJson('/auth/google/register', ['role' => 'admin', 'phone' => '0791234567'])
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->assertDatabaseCount('users', 0);

        $this->postJson('/auth/google/register', [
            'role' => 'seeker', 'phone' => '0791234567',
            'email_authoritative' => true, 'requires_otp' => false,
        ])->assertStatus(202);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertNull(User::where('email', $identity['email'])->firstOrFail()->email_verified_at);
    }

    public function test_google_registration_invalidates_an_unfinished_email_registration(): void
    {
        $identity = $this->identity();
        $identity['email'] = 'unfinished@gmail.com';
        $identity['email_authoritative'] = true;
        $this->postJson('/api/v1/auth/register', [
            'full_name' => 'Pending name', 'email' => $identity['email'],
            'role' => 'seeker', 'phone' => '0791234567', 'password' => 'Test-account-password',
        ])->assertStatus(202);
        $user = User::where('email', $identity['email'])->firstOrFail();
        $otp = $user->authTokens()->firstOrFail();

        $this->withSession(['google.identity' => $identity])
            ->postJson('/auth/google/register', ['role' => 'owner', 'phone' => '0781234567'])
            ->assertOk()->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.role', 'owner');

        $this->assertNotNull($otp->refresh()->consumed_at);
        $this->assertSame($identity['google_id'], $user->refresh()->google_id);
        $this->assertDatabaseCount('users', 1);
    }

    #[DataProvider('registrationRoles')]
    public function test_google_registration_requires_otp_then_allows_login(string $role): void
    {
        $identity = $this->identity();
        $this->withSession(['google.identity' => $identity])
            ->postJson('/auth/google/register', ['role' => $role, 'phone' => '0791234567'])
            ->assertStatus(202);

        $user = User::where('email', $identity['email'])->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->google_id);
        $this->assertNull($user->phone);

        $notification = Notification::sent($user, EmailVerificationNotification::class)->last();
        $this->assertNotNull($notification);
        $lines = implode("\n", $notification->toMail($user)->introLines);
        $this->assertSame(1, preg_match('/^[0-9]{6}$/m', $lines, $matches));

        $this->postJson('/auth/google/verify', ['code' => $matches[0]])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.role', $role)
            ->assertJsonPath('data.user.phone', '+962791234567')
            ->assertJsonStructure(['data' => ['access_token', 'token_type', 'expires_at', 'user']])
            ->assertSessionMissing('google.identity');

        $user->refresh();
        $this->assertSame($identity['google_id'], $user->google_id);
        $this->assertSame('+962791234567', $user->phone);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->password);

        $this->withSession(['google.identity' => $identity])
            ->postJson('/auth/google/login')
            ->assertOk()->assertJsonPath('data.user.id', $user->id);
        $this->assertDatabaseCount('users', 1);
    }

    public static function registrationRoles(): array
    {
        return [['seeker'], ['owner']];
    }

    public function test_google_registration_requires_a_valid_phone(): void
    {
        $this->withSession(['google.identity' => $this->identity()])
            ->postJson('/auth/google/register', ['role' => 'owner'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');

        $this->postJson('/auth/google/register', ['role' => 'owner', 'phone' => '123'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->assertDatabaseCount('users', 0);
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
        $this->withSession(['google.identity' => $identity])
            ->getJson('/auth/google/session')->assertOk()
            ->assertJsonPath('data.action', 'register')->assertJsonPath('data.requires_otp', true)
            ->assertJsonMissingPath('data.requested_role');
        $user = User::factory()->create(['email' => $identity['email'], 'role' => UserRole::OWNER]);
        $this->getJson('/auth/google/session')->assertOk()->assertJsonPath('data.action', 'link');
        $user->google_id = $identity['google_id'];
        $user->save();
        $this->getJson('/auth/google/session')->assertOk()->assertJsonPath('data.action', 'login');
        $user->role = UserRole::ADMIN;
        $user->save();
        $this->getJson('/auth/google/session')->assertOk()->assertJsonPath('data.action', 'unavailable');
    }

    #[DataProvider('googleEmailTypes')]
    public function test_google_service_checks_who_controls_verified_email(string $email, ?string $domain, bool $authoritative): void
    {
        $raw = ['email_verified' => true];
        if ($domain !== null) {
            $raw['hd'] = $domain;
        }
        $googleUser = (new GoogleUser())->setRaw($raw)->map([
            'id' => 'google-test-id', 'email' => $email, 'name' => 'Google User',
        ]);
        $driver = \Mockery::mock();
        $driver->shouldReceive('user')->once()->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($driver);

        $identity = (new GoogleAuthService())->identity();
        $this->assertSame($authoritative, $identity['email_authoritative']);
    }

    public static function googleEmailTypes(): array
    {
        return [
            ['user@gmail.com', null, true],
            ['user@example.com', 'example.com', true],
            ['user@example.com', null, false],
        ];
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
