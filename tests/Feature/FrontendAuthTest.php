<?php

namespace Tests\Feature;

use App\Services\Auth\GoogleAuthService;
use Tests\TestCase;

class FrontendAuthTest extends TestCase
{
    public function test_auth_pages_render_and_use_baytak_endpoints(): void
    {
        $this->withoutVite();

        foreach ([
            '/login' => '/api/v1/auth/login',
            '/register?role=seeker' => '/api/v1/auth/register',
            '/register?role=owner' => '/api/v1/auth/register',
            '/forgot-password' => '/api/v1/auth/forgot-password',
            '/admin/login' => '/api/v1/admin/auth/login',
            '/google/continue' => '/auth/google/link',
        ] as $page => $endpoint) {
            $this->get($page)->assertOk()->assertSee($endpoint);
        }

        $this->get('/account')->assertOk()->assertSee('account-details');
        $this->get('/login?lang=ar')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('dir="rtl"', false);
    }

    public function test_registration_uses_one_form_with_role_choices_phone_and_otp(): void
    {
        $this->withoutVite();
        $this->get('/register')->assertOk()->assertSee('name="role" value="seeker" checked', false)
            ->assertSee('name="role" value="owner"', false)->assertSee('name="phone"', false);
        $this->get('/register?role=owner')->assertOk()->assertSee('name="role" value="owner" checked', false)
            ->assertSee('data-otp-modal')->assertSee('data-password-toggle')->assertSee('minlength="12"', false)
            ->assertDontSee('name="password_confirmation"', false);
        $this->get('/google/continue')->assertOk()->assertSee('name="phone"', false)
            ->assertSee('name="role" value="owner"', false);
        $this->get('/login')->assertOk()->assertDontSee('name="role"', false)
            ->assertDontSee(route('ui.admin.login'));
        $this->get('/')->assertOk()->assertSee('bi bi-bell')->assertSee('bi bi-chat-dots')->assertSee('bi bi-person-circle');
        $this->get('/owner/profile')->assertOk()->assertSee('data-workspace="owner"', false);
    }

    public function test_navigation_uses_single_register_link_and_language_icon(): void
    {
        $this->withoutVite();
        $this->get('/')->assertOk()->assertSee('class="nav-login"', false)
            ->assertSee('data-register-link class="btn nav-register"', false)
            ->assertDontSee('Register as seeker')->assertDontSee('Register as owner');
        foreach (['/', '/login', '/register', '/owner/profile', '/admin/login'] as $url) {
            $this->get($url)->assertOk()->assertSee('class="baytak-language"', false)
                ->assertSee('bi bi-translate', false)->assertDontSee('>العربية</span>', false)
                ->assertDontSee('>English</span>', false);
        }
    }

    public function test_google_registration_is_independent_of_the_email_form_role(): void
    {
        $this->withoutVite();

        foreach (['/register', '/register?role=owner'] as $url) {
            $response = $this->get($url)->assertOk()
                ->assertSeeInOrder(['Continue with Google', 'Or register with email', 'Account type'])
                ->assertSee(route('google.redirect', ['ui' => 1]));
            $this->assertSame(1, substr_count($response->getContent(), 'data-google-register-link'));
            $response->assertDontSee('ui=1&amp;role=', false);
        }
        $this->get('/google/continue')->assertOk()
            ->assertSee('Choose your account type')
            ->assertSee('name="role" value="seeker"', false)
            ->assertSee('name="role" value="owner"', false)
            ->assertDontSee('name="role" value="seeker" checked', false)
            ->assertDontSee('name="role" value="owner" checked', false)
            ->assertSee('name="phone"', false);
    }

    public function test_google_browser_flow_returns_to_the_frontend(): void
    {
        $this->mock(GoogleAuthService::class, function ($mock) {
            $mock->shouldReceive('identity')->once()->andReturn([
                'google_id' => 'frontend-google-test-id',
                'full_name' => 'Frontend Test',
                'email' => 'frontend@example.test',
            ]);
        });

        $this->withSession(['google.web' => true])
            ->get('/auth/google/callback')
            ->assertRedirect(route('ui.google'))
            ->assertSessionHas('google.identity.email', 'frontend@example.test')
            ->assertSessionMissing('google.web');
    }
}
