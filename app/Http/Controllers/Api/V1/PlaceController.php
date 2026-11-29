<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class PlaceController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'q' => ['required_without:lat', 'prohibits:lat,lon', 'nullable', 'string', 'min:2', 'max:200'],
            'lat' => ['required_without:q', 'required_with:lon', 'nullable', 'numeric', 'between:29,33.5'],
            'lon' => ['required_with:lat', 'nullable', 'numeric', 'between:34.5,39.5'],
            'lang' => ['nullable', 'in:ar,en'],
        ]);
        $forward = isset($data['q']);
        $params = $forward
            ? ['q' => $data['q'], 'bbox' => '34.5,29,39.5,33.5', 'limit' => 8]
            : ['lat' => $data['lat'], 'lon' => $data['lon'], 'radius' => 5, 'limit' => 3];
        // Use the local-language response for Arabic rather than forcing an unsupported language.
        if (($data['lang'] ?? 'en') === 'en') $params['lang'] = 'en';
        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(8)
                ->withHeaders(['Accept-Language' => $data['lang'] ?? 'en'])
                ->get('https://photon.komoot.io/'.($forward ? 'api/' : 'reverse'), $params);
        } catch (ConnectionException) {
            return ApiResponse::error('Place search is temporarily unavailable.', 503);
        }
        if (!$response->successful() || !is_array($response->json('features'))) {
            return ApiResponse::error('Place search is temporarily unavailable.', 503);
        }
        $features = collect($response->json('features'))->filter(function ($feature) {
            if (!is_array($feature)) return false;
            $point = $feature['geometry']['coordinates'] ?? [];
            $country = $feature['properties']['countrycode'] ?? null;
            return is_string($country) && strtoupper($country) === 'JO'
                && is_array($point) && array_keys($point) === [0, 1] && is_numeric($point[0]) && is_numeric($point[1])
                && $point[0] >= 34.5 && $point[0] <= 39.5 && $point[1] >= 29 && $point[1] <= 33.5;
        })->values()->all();
        return ApiResponse::success(['features' => $features]);
    }
}
