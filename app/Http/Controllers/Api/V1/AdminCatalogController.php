<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Amenity;
use App\Models\Location;
use App\Models\Property;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminCatalogController extends Controller
{
    public function locations(): JsonResponse
    {
        return ApiResponse::success(Location::orderBy('name_en')->get());
    }

    public function amenities(): JsonResponse
    {
        return ApiResponse::success(Amenity::orderBy('name_en')->get());
    }

    public function storeLocation(Request $request): JsonResponse
    {
        return ApiResponse::success(Location::create($this->locationData($request)), status: 201);
    }

    public function updateLocation(Request $request, int $location): JsonResponse
    {
        $model = Location::findOrFail($location);
        $model->update($this->locationData($request, $model));

        return ApiResponse::success($model->refresh());
    }

    public function destroyLocation(int $location): JsonResponse
    {
        // Keep existing property references intact.
        Location::findOrFail($location)->update(['is_active' => false]);

        return ApiResponse::success(message: 'Location deactivated.');
    }

    public function storeAmenity(Request $request): JsonResponse
    {
        return ApiResponse::success(Amenity::create($this->amenityData($request)), status: 201);
    }

    public function updateAmenity(Request $request, int $amenity): JsonResponse
    {
        $model = Amenity::findOrFail($amenity);
        $model->update($this->amenityData($request, $model));

        return ApiResponse::success($model->refresh());
    }

    public function destroyAmenity(int $amenity): JsonResponse
    {
        Amenity::findOrFail($amenity)->update(['is_active' => false]);

        return ApiResponse::success(message: 'Amenity deactivated.');
    }

    private function locationData(Request $request, ?Location $location = null): array
    {
        $unique = Rule::unique('locations', 'slug');
        if ($location) {
            $unique->ignore($location->id);
        }

        $data = $request->validate([
            'name_ar' => ['required', 'string', 'max:150'],
            'name_en' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $unique],
            'type' => ['required', Rule::in($location ? [$location->type] : ['governorate', 'area'])],
            'parent_id' => [
                'required_if:type,area', 'prohibited_if:type,governorate', 'nullable', 'integer',
                Rule::exists('locations', 'id')->where('type', 'governorate'),
            ],
            'latitude' => ['nullable', 'numeric', 'between:29,33.5'],
            'longitude' => ['nullable', 'numeric', 'between:34.5,39.5'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($data['type'] === 'governorate') {
            $data['parent_id'] = null;
        }

        return $data;
    }

    private function amenityData(Request $request, ?Amenity $amenity = null): array
    {
        $unique = Rule::unique('amenities', 'slug');
        if ($amenity) {
            $unique->ignore($amenity->id);
        }

        return $request->validate([
            'name_ar' => ['required', 'string', 'max:150'],
            'name_en' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $unique],
            'icon' => ['nullable', 'string', 'max:100'],
            'applicable_types' => ['nullable', 'array', 'min:1', 'max:5'],
            'applicable_types.*' => ['distinct', Rule::in(Property::TYPES)],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
