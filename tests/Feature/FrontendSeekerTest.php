<?php

namespace Tests\Feature;

use Tests\TestCase;

class FrontendSeekerTest extends TestCase
{
    public function test_seeker_pages_render_dynamic_account_sections(): void
    {
        $this->withoutVite();
        $this->get('/seeker')->assertRedirect('/bookings');
        $this->get('/bookings')->assertOk()->assertSee('My bookings')->assertSee('nav-search')->assertSee('bi bi-heart')->assertSee('bi bi-bookmark');

        foreach ([
            '/favorites' => 'property-card-template',
            '/saved-searches' => 'data-match-panel',
            '/ai-search' => 'data-ai-search',
            '/notifications' => 'data-unread-count',
            '/reviews' => 'review-edit-template',
        ] as $page => $marker) {
            $this->get($page)->assertOk()->assertSee('data-seeker-panel')->assertSee($marker);
        }
        $this->get('/ai-search?lang=ar')->assertRedirect('/ai-search');
        $this->get('/ai-search')->assertOk()->assertSee('dir="rtl"', false);
    }

    public function test_listing_and_booking_pages_offer_seeker_actions(): void
    {
        $this->withoutVite();

        $this->get('/discover')->assertOk()->assertSee('data-save-manual')
            ->assertSee('name="radius_km"', false)->assertSee('data-favorite-button');
        $this->get('/properties/42')->assertOk()->assertSee('data-favorite-button');
        $this->get('/bookings/42')->assertOk()->assertSee('data-booking-review')
            ->assertSee('name="rating"', false)->assertSee('name="cleanliness_rating"', false);
        $this->get('/seeker/profile')->assertOk()->assertSee('data-profile-form');
    }
}
