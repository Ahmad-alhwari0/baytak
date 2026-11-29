<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlaceLookupTest extends TestCase
{
    public function test_place_lookup_proxies_photon_and_keeps_only_jordan_results(): void
    {
        Http::preventStrayRequests();
        $feature = fn ($country, $point) => [
            'type'=>'Feature', 'geometry'=>['type'=>'Point','coordinates'=>$point],
            'properties'=>['countrycode'=>$country,'state'=>'Zarqa','district'=>'Test district'],
        ];
        $valid = $feature('JO', [36.09, 32.07]);
        Http::fake(['https://photon.komoot.io/*'=>Http::response(['features'=>[
            $valid, $feature('PS',[35.2,31.7]), $feature('JO',[0,0]),
        ]])]);
        $this->getJson('/api/v1/places?q=Zarqa&lang=ar')->assertOk()->assertJsonPath('data.features', [$valid]);
        $this->getJson('/api/v1/places?lat=32.07&lon=36.09&lang=en')->assertOk()->assertJsonPath('data.features', [$valid]);
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://photon.komoot.io/api/') && str_contains($request->url(), 'q=Zarqa'));
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://photon.komoot.io/reverse') && str_contains($request->url(), 'lat=32.07'));
    }

    public function test_lookup_validates_input_and_handles_provider_failure(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://photon.komoot.io/*'=>Http::response([], 503)]);
        $this->getJson('/api/v1/places?lat=10&lon=36')->assertUnprocessable();
        $this->getJson('/api/v1/places?lat=32')->assertUnprocessable();
        $this->getJson('/api/v1/places?q=Zarqa&lat=32&lon=36')->assertUnprocessable();
        Http::assertNothingSent();
        $this->getJson('/api/v1/places?q=Zarqa')->assertStatus(503);
    }
}
