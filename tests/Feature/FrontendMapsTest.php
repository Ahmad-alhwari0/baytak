<?php

namespace Tests\Feature;

use Tests\TestCase;

class FrontendMapsTest extends TestCase
{
    public function test_map_panels_use_existing_marketplace_and_account_pages(): void
    {
        $this->withoutVite();

        $this->get('/discover')->assertOk()->assertSee('data-map="discover"', false)
            ->assertSee('data-location-search')->assertSee('data-map-auto')->assertSee('name="radius_km"', false)->assertSee('type="hidden" name="latitude"', false)->assertDontSee('data-map="search"', false);
        $this->get('/properties/42')->assertOk()->assertSee('data-map="property"', false)
            ->assertSee('Property location')->assertDontSee('data-house-rules-panel');
    }

    public function test_private_map_controls_render_with_language_switch(): void
    {
        $this->withoutVite();

        $this->get('/owner/properties/new')->assertOk()->assertSee('data-map="owner"', false)
            ->assertSee('type="hidden" name="latitude"', false)->assertSee('type="hidden" name="longitude"', false)->assertDontSee('name="max_guests"', false)->assertDontSee('name="house_rules"', false)->assertDontSee('name="included_services"', false)->assertSee('Create property')
            ->assertSee('data-location-search')->assertSee('data-place-find')
            ->assertSee('data-governorate')->assertSee('data-area-name')
            ->assertDontSee('name="arrival_instructions"', false)
            ->assertDontSee('name="check_in_time"', false)->assertDontSee('name="check_out_time"', false);
        $this->get('/admin/locations')->assertOk()->assertSee('catalog-map-template')->assertSee('data-map="catalog"', false);
        $this->get('/bookings/42')->assertOk()->assertSee('data-booked-map-panel hidden', false);
        $this->get('/owner/properties/new?lang=ar')->assertRedirect('/owner/properties/new');
        $this->get('/owner/properties/new')->assertOk()->assertSee('dir="rtl"', false)->assertSee('اختيار على الخريطة');
    }
}
