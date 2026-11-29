<?php

namespace Tests\Feature;

use Tests\TestCase;

class FrontendOwnerTest extends TestCase
{
    public function test_owner_pages_render_dynamic_sections(): void
    {
        $this->withoutVite();

        foreach ([
            '/owner' => 'data-owner-summary',
            '/owner/properties' => 'data-owner-list',
            '/owner/properties/new' => 'data-owner-property-form',
            '/owner/properties/42' => 'data-owner-prices',
            '/owner/verification' => 'data-owner-identity-form',
            '/owner/bookings' => 'data-owner-list',
            '/owner/bookings/42' => 'data-booking="42"',
            '/owner/payouts' => 'data-owner-list',
            '/owner/discounts' => 'data-owner-discount',
            '/owner/reviews' => 'data-owner-list',
        ] as $page => $marker) {
            $this->get($page)->assertOk()->assertSee('data-owner-panel')->assertSee($marker, false);
        }
        $this->get('/owner?lang=ar')->assertRedirect('/owner');
        $this->get('/owner')->assertOk()->assertSee('dir="rtl"', false);
    }

    public function test_owner_forms_expose_real_property_and_verification_fields(): void
    {
        $this->withoutVite();

        $this->get('/owner/properties/42')->assertOk()
            ->assertSee('name="latitude"', false)->assertSee('name="longitude"', false)
            ->assertSee('name="document_type" value="title_deed"', false)
            ->assertSee('data-owner-block')->assertSee('data-calendar-dialog')->assertSee('data-owner-image');
        $this->get('/owner/verification')->assertOk()->assertSee('name="id_front"', false)
            ->assertSee('name="id_back"', false)->assertSee('name="phone"', false)
            ->assertSee('Your identity documents are private and reviewed by authorized administrators.')
            ->assertSee('Go to owner dashboard');
        $this->get('/owner/profile')->assertOk()->assertSee('data-profile-form')
            ->assertSee('data-remove-avatar')->assertSee('data-sidebar-role="owner"', false)
            ->assertSee('data-sidebar-collapse');
    }
}
