<?php

namespace Tests\Feature;

use Tests\TestCase;

class FrontendMarketplaceTest extends TestCase
{
    public function test_home_and_discover_render_dynamic_listing_shells(): void
    {
        $this->withoutVite();

        $this->get('/')->assertOk()
            ->assertSee('property-card-template')
            ->assertSee('data-property-list')
            ->assertSee('Latest published properties');
        $this->get('/discover')->assertOk()
            ->assertSee('data-filters')
            ->assertSee('name="rental_period"', false)
            ->assertSee('name="location_id"', false)
            ->assertSee('property-card-template');
    }

    public function test_property_page_and_language_switch(): void
    {
        $this->withoutVite();

        $this->get('/properties/42')->assertOk()->assertSee('data-property-id="42"', false);
        $this->get('/properties/invalid')->assertNotFound();
        $this->get('/discover?lang=ar')->assertRedirect('/discover');
        $this->get('/discover')->assertOk()->assertSee('dir="rtl"', false);
    }

    public function test_property_booking_form_and_reviews_render(): void
    {
        $this->withoutVite();

        $this->get('/properties/42')->assertOk()
            ->assertSee('data-booking-request')
            ->assertSee('name="rental_period"', false)
            ->assertSee('name="start_date"', false)
            ->assertSee('name="duration"', false)
            ->assertSee('name="coupon_code"', false)
            ->assertDontSee('name="guests_count"', false)
            ->assertSee('data-calendar-dialog')->assertSee('data-calendar-months')
            ->assertSee('data-check-availability')
            ->assertSee('data-property-reviews');
    }

    public function test_booking_pages_render_payment_and_cancellation_controls(): void
    {
        $this->withoutVite();

        $this->get('/bookings')->assertOk()->assertSee('data-booking-cards');
        $this->get('/bookings/42')->assertOk()
            ->assertSee('data-booking-id="42"', false)
            ->assertSee('data-booking-pay')
            ->assertSee('name="payment_method"', false)
            ->assertSee('data-booking-cancel')
            ->assertSee('data-booking-payments');
        $this->get('/bookings/invalid')->assertNotFound();
        $this->get('/bookings?lang=ar')->assertRedirect('/bookings');
        $this->get('/bookings')->assertOk()->assertSee('dir="rtl"', false);
    }

}
