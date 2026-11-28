<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PropertyResource;
use App\Models\Favorite;
use App\Models\Property;
use App\Support\ApiResponse;
use App\Support\PaginatedResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FavoriteController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $page = $request->user()->favorites()
            ->whereHas('property', fn ($property) => $property->visible())
            ->with(['property' => fn ($property) => $property->withPublicDetails()])
            ->latest('id')
            ->paginate($data['per_page'] ?? 15);

        $items = $page->getCollection()->map(fn ($favorite) => [
            'id' => $favorite->id,
            'price_drop_alert_enabled' => $favorite->price_drop_alert_enabled,
            'watched_rental_period' => $favorite->watched_rental_period,
            'property' => PropertyResource::make($favorite->property)->resolve($request),
        ])->values()->all();

        return ApiResponse::success(PaginatedResponse::data($page, $items));
    }

    public function store(Request $request, int $property)
    {
        $data = $request->validate([
            'price_drop_alert_enabled' => ['sometimes', 'boolean'],
            'watched_rental_period' => ['nullable', Rule::in(Property::PERIODS)],
        ]);
        $user = $request->user();

        $favorite = DB::transaction(function () use ($user, $property, $data) {
            $listing = Property::visible()->lockForUpdate()->findOrFail($property);
            $favorite = $user->favorites()->where('property_id', $property)->first() ?? new Favorite();

            // Keep existing alert preferences when the request does not include them.
            $favorite->forceFill([
                'user_id' => $user->id,
                'property_id' => $property,
                'price_drop_alert_enabled' => $favorite->price_drop_alert_enabled ?? false,
                ...$data,
            ]);

            if ($favorite->price_drop_alert_enabled) {
                $hasActivePeriod = $favorite->watched_rental_period
                    && $listing->prices()->where('rental_period', $favorite->watched_rental_period)
                        ->where('is_active', true)->exists();

                abort_unless($hasActivePeriod, 422, 'Choose an active rental period for price alerts.');
            }

            $favorite->save();

            return $favorite->refresh();
        }, 3);

        return ApiResponse::success($favorite->only(['id', 'property_id', 'price_drop_alert_enabled', 'watched_rental_period']));
    }

    public function destroy(Request $request, int $property)
    {
        $request->user()->favorites()->where('property_id', $property)->delete();

        return ApiResponse::success(message: 'Favorite removed.');
    }
}
