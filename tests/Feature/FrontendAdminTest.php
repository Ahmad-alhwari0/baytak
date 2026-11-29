<?php

namespace Tests\Feature;

use Tests\TestCase;

class FrontendAdminTest extends TestCase
{
    public function test_admin_pages_render_dynamic_sections(): void
    {
        $this->withoutVite();

        foreach (['', '/users', '/identity-verifications', '/properties', '/bookings', '/payments', '/payouts', '/discounts', '/reviews', '/locations', '/amenities', '/settings', '/moderation-logs', '/conversations', '/audit-logs'] as $suffix) {
            $this->get('/admin'.$suffix)->assertOk()->assertSee('data-admin-panel')->assertSee('data-admin-list')->assertSee('data-admin-content', false);
        }
        $this->get('/admin/properties/42')->assertOk()->assertSee('data-property="42"', false);
        $this->get('/admin/bookings/42')->assertOk()->assertSee('data-booking="42"', false);
        $this->get('/admin?lang=ar')->assertRedirect('/admin');
        $this->get('/admin')->assertOk()->assertSee('dir="rtl"', false);
    }

    public function test_admin_pages_use_existing_admin_login_and_protected_api(): void
    {
        $this->withoutVite();

        $this->get('/admin')->assertOk()->assertSee('/admin/login')->assertSee('data-admin-content class="workspace-content" hidden', false);
        $this->get('/admin/profile')->assertOk()->assertSee('data-profile-form')
            ->assertSee('data-remove-avatar')->assertSee('data-sidebar-role="admin"', false);
        $this->getJson('/api/v1/admin/dashboard')->assertUnauthorized();
        $this->getJson('/api/v1/admin/identity-verifications/1/documents/front')->assertUnauthorized();
        $this->getJson('/api/v1/admin/property-verifications/1/document')->assertUnauthorized();
    }
}
