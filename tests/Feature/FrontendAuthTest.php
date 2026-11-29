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

    public function test_registration_uses_external_role_choices_otp_modal_and_password_visibility(): void
    {
        $this->withoutVite();
        $this->get('/register')->assertOk()->assertSee('role=seeker')->assertSee('role=owner');
        $this->get('/register?role=owner')->assertOk()->assertSee('name="role" value="owner"', false)
            ->assertSee('data-otp-modal')->assertSee('data-password-toggle')->assertSee('minlength="12"', false)
            ->assertDontSee('name="password_confirmation"', false);
        $this->get('/')->assertOk()->assertSee('bi bi-bell')->assertSee('bi bi-chat-dots')->assertSee('bi bi-person-circle');
        $this->get('/owner/profile')->assertOk()->assertSee('data-workspace="owner"', false);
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
