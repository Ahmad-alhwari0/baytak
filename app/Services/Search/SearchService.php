<?php

namespace App\Services\Search;

use App\Models\Property;
use App\Models\SavedSearch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SearchService
{
    public function filters(array $input): array
    {
        $rules = [
            'location_id' => ['sometimes', 'integer', Rule::exists('locations', 'id')->where('is_active', true)],
            'property_type' => ['sometimes', Rule::in(Property::TYPES)],
            'furnishing_status' => ['sometimes', Rule::in(['furnished', 'unfurnished', 'semi_furnished'])],
            'rental_period' => ['required_with:min_price,max_price', Rule::in(Property::PERIODS)],
            'min_price' => ['sometimes', 'numeric', 'min:0', 'max:999999999', 'decimal:0,3'],
            'max_price' => ['sometimes', 'numeric', 'min:0', 'max:999999999', 'decimal:0,3', ...(isset($input['min_price']) ? ['gte:min_price'] : [])],
            'bedrooms' => ['sometimes', 'integer', 'between:0,100'],
            'max_guests' => ['sometimes', 'integer', 'between:1,1000'],
            'amenity_ids' => ['sometimes', 'array', 'max:20'],
            'amenity_ids.*' => ['integer', 'distinct', Rule::exists('amenities', 'id')->where('is_active', true)],
            'latitude' => ['required_with:longitude,radius_km', 'numeric', 'between:29,34'],
            'longitude' => ['required_with:latitude,radius_km', 'numeric', 'between:34,40'],
            'radius_km' => ['required_with:latitude,longitude', 'numeric', 'between:1,100'],
        ];

        $filters = Validator::make($input, $rules)->validate();

        // Normalize values so equivalent searches have the same hash.
        foreach (['location_id', 'bedrooms', 'max_guests'] as $key) {
            if (isset($filters[$key])) {
                $filters[$key] = (int) $filters[$key];
            }
        }
        foreach (['min_price', 'max_price'] as $key) {
            if (isset($filters[$key])) {
                $filters[$key] = number_format((float) $filters[$key], 3, '.', '');
            }
        }
        foreach (['latitude', 'longitude', 'radius_km'] as $key) {
            if (isset($filters[$key])) {
                $filters[$key] = number_format((float) $filters[$key], $key === 'radius_km' ? 2 : 7, '.', '');
            }
        }
        if (isset($filters['amenity_ids'])) {
            $filters['amenity_ids'] = array_map('intval', $filters['amenity_ids']);
            sort($filters['amenity_ids']);
            if (!$filters['amenity_ids']) {
                unset($filters['amenity_ids']);
            }
        }
        if (!$filters) {
            throw ValidationException::withMessages([
                'filters' => ['Provide at least one supported property search criterion.'],
            ]);
        }
        ksort($filters);

        return $filters;
    }

    public function query(array $filters, int $threshold = 75): Builder
    {
        $query = Property::visible()->select('properties.*');
        $requiredMatches = $this->applyRequiredFilters($query, $filters);
        $optionalMatches = [];
        $bindings = [];

        // Each matching preference earns one point.
        if (isset($filters['bedrooms'])) {
            $optionalMatches[] = 'CASE WHEN properties.bedrooms >= ? THEN 1 ELSE 0 END';
            $bindings[] = $filters['bedrooms'];
        }
        if (isset($filters['furnishing_status'])) {
            $optionalMatches[] = 'CASE WHEN properties.furnishing_status = ? THEN 1 ELSE 0 END';
            $bindings[] = $filters['furnishing_status'];
        }
        foreach ($filters['amenity_ids'] ?? [] as $id) {
            $optionalMatches[] = 'CASE WHEN EXISTS (SELECT 1 FROM property_amenities pa JOIN amenities a ON a.id=pa.amenity_id WHERE pa.property_id=properties.id AND pa.amenity_id=? AND a.is_active=1) THEN 1 ELSE 0 END';
            $bindings[] = $id;
        }

        // Required filters already matched; each optional filter contributes 0 or 1.
        $criteriaCount = max(1, $requiredMatches + count($optionalMatches));
        $matchedPoints = implode(' + ', [(string) $requiredMatches, ...$optionalMatches]);
        $score = '100.0 * ('.$matchedPoints.') / '.$criteriaCount;

        // Use bound parameters for every user or AI value, including the threshold.
        return $query->selectRaw('ROUND('.$score.') AS match_score', $bindings)
            ->whereRaw('('.$score.') >= ?', [...$bindings, $threshold]);
    }

    private function applyRequiredFilters(Builder $query, array $filters): int
    {
        $count = 0;
        if (isset($filters['location_id'])) {
            $id = $filters['location_id'];
            $query->whereHas('location', fn ($location) => $location->where(
                fn ($area) => $area->where('id', $id)->orWhere('parent_id', $id)
            ));
            $count++;
        }
        if (isset($filters['property_type'])) {
            $query->where('properties.property_type', $filters['property_type']);
            $count++;
        }
        if (isset($filters['max_guests'])) {
            $query->where('properties.max_guests', '>=', $filters['max_guests']);
            $count++;
        }
        if (isset($filters['rental_period'])) {
            $query->whereHas('prices', function ($prices) use ($filters) {
                $prices->where('is_active', true)->where('rental_period', $filters['rental_period']);
                if (isset($filters['min_price'])) {
                    $prices->where('price', '>=', $filters['min_price']);
                }
                if (isset($filters['max_price'])) {
                    $prices->where('price', '<=', $filters['max_price']);
                }
            });
            $count++;
        }
        if (isset($filters['latitude'], $filters['longitude'], $filters['radius_km'])) {
            // Distance in km between the search point and the public area coordinates.
            $distance = '6371 * ACOS(LEAST(1,GREATEST(-1,COS(RADIANS(?))*COS(RADIANS(latitude))*COS(RADIANS(longitude)-RADIANS(?))+SIN(RADIANS(?))*SIN(RADIANS(latitude)))))';
            $query->whereHas('location', fn ($location) => $location
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->whereRaw($distance.' <= ?', [
                    $filters['latitude'],
                    $filters['longitude'],
                    $filters['latitude'],
                    $filters['radius_km'],
                ]));
            $count++;
        }

        return $count;
    }

    public function results(array $filters, int $threshold, int $perPage): LengthAwarePaginator
    {
        return $this->query($filters, $threshold)
            ->withPublicDetails()
            ->orderByDesc('match_score')
            ->latest('published_at')
            ->latest('id')
            ->paginate($perPage);
    }

    public function save(User $user, array $data, ?int $id = null): SavedSearch
    {
        return DB::transaction(function () use ($user, $data, $id) {
            // Serialize changes for this user so concurrent requests cannot exceed the limit.
            User::lockForUpdate()->findOrFail($user->id);
            $search = $id === null ? new SavedSearch() : $user->savedSearches()->findOrFail($id);
            $filters = $data['filters'] ?? $search->filters;
            $hash = hash('sha256', json_encode($filters, JSON_THROW_ON_ERROR));

            $duplicates = $user->savedSearches()->where('filters_hash', $hash);
            if ($id !== null) {
                $duplicates->where('id', '!=', $id);
            }
            abort_if($duplicates->exists(), 409, 'This search already exists.');
            if ($id === null) {
                abort_if($user->savedSearches()->count() >= config('baytak_ai.max_saved_searches'), 409, 'Saved search limit reached.');
            }

            $search->forceFill([
                'user_id' => $user->id,
                'name' => $data['name'] ?? $search->name,
                'search_type' => $data['search_type'] ?? $search->search_type ?? 'manual',
                'original_query' => array_key_exists('original_query', $data) ? $data['original_query'] : $search->original_query,
                'filters' => $filters,
                'filters_hash' => $hash,
                'minimum_match_score' => $data['minimum_match_score'] ?? $search->minimum_match_score ?? config('baytak_ai.minimum_match_score'),
                'alerts_enabled' => $data['alerts_enabled'] ?? $search->alerts_enabled ?? true,
                'price_drop_alert_enabled' => $data['price_drop_alert_enabled'] ?? $search->price_drop_alert_enabled ?? true,
                'is_active' => $data['is_active'] ?? $search->is_active ?? true,
            ]);
            foreach (['location_id', 'property_type', 'rental_period', 'min_price', 'max_price', 'latitude', 'longitude', 'radius_km'] as $field) {
                $search->{$field} = $filters[$field] ?? null;
            }
            $search->save();

            return $search->refresh();
        }, 3);
    }
}
