<?php

use App\Http\Controllers\Api\V1\AdminCatalogController;
use App\Http\Controllers\Api\V1\AdminPropertyController;
use App\Http\Controllers\Api\V1\OwnerPropertyController;
use App\Http\Controllers\Api\V1\PropertyController;
use App\Http\Controllers\Api\V1\PlaceController;
use App\Http\Controllers\Api\V1\VerificationController;
use App\Http\Middleware\AuditMutation;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('places', PlaceController::class)->middleware('throttle:30,1');
    Route::get('locations', [PropertyController::class, 'locations']);
    Route::get('amenities', [PropertyController::class, 'amenities']);
    Route::get('properties', [PropertyController::class, 'index']);
    Route::get('properties/{property}', [PropertyController::class, 'show'])->whereNumber('property');
    Route::get('properties/{property}/images/{image}', [PropertyController::class, 'image'])
        ->whereNumber(['property', 'image']);

    Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureRole::class . ':owner,admin'])
        ->get('private/properties/{property}/images/{image}', [PropertyController::class, 'privateImage'])->whereNumber(['property', 'image']);

    Route::prefix('owner')->middleware([
        'auth:sanctum',
        EnsureActiveAccount::class,
        EnsureRole::class . ':owner',
        AuditMutation::class
    ])->group(function () {
        Route::patch('profile/phone', [OwnerPropertyController::class, 'phone']);
        Route::get('identity-verification', [VerificationController::class, 'ownerIdentity']);
        Route::post('identity-verification', [VerificationController::class, 'submitIdentity']);
        Route::get('properties', [OwnerPropertyController::class, 'index']);
        Route::post('properties', [OwnerPropertyController::class, 'store']);
        Route::get('properties/{property}', [OwnerPropertyController::class, 'show'])->whereNumber('property');
        Route::patch('properties/{property}', [OwnerPropertyController::class, 'update'])->whereNumber('property');
        Route::delete('properties/{property}', [OwnerPropertyController::class, 'destroy'])
            ->whereNumber('property');
        Route::put('properties/{property}/prices', [OwnerPropertyController::class, 'prices'])
            ->whereNumber('property');
        Route::post('properties/{property}/images', [OwnerPropertyController::class, 'addImage'])
            ->whereNumber('property');
        Route::patch('properties/{property}/images/{image}/primary', [OwnerPropertyController::class, 'primaryImage'])
            ->whereNumber(['property', 'image']);
        Route::delete('properties/{property}/images/{image}', [OwnerPropertyController::class, 'deleteImage'])
            ->whereNumber(['property', 'image']);
        Route::post('properties/{property}/submit', [OwnerPropertyController::class, 'submit'])
            ->whereNumber('property');
        Route::post('properties/{property}/unpublish', [OwnerPropertyController::class, 'unpublish'])
            ->whereNumber('property');
        Route::get('properties/{property}/verification', [VerificationController::class, 'ownerPropertyVerification'])
            ->whereNumber('property');
    });

    Route::prefix('admin')->middleware([
        'auth:sanctum',
        EnsureActiveAccount::class,
        EnsureRole::class . ':admin',
        AuditMutation::class
    ])->group(function () {
        Route::get('locations', [AdminCatalogController::class, 'locations']);
        Route::post('locations', [AdminCatalogController::class, 'storeLocation']);
        Route::put('locations/{location}', [AdminCatalogController::class, 'updateLocation'])
            ->whereNumber('location');
        Route::delete('locations/{location}', [AdminCatalogController::class, 'destroyLocation'])
            ->whereNumber('location');
        Route::get('amenities', [AdminCatalogController::class, 'amenities']);
        Route::post('amenities', [AdminCatalogController::class, 'storeAmenity']);
        Route::put('amenities/{amenity}', [AdminCatalogController::class, 'updateAmenity'])
            ->whereNumber('amenity');
        Route::delete('amenities/{amenity}', [AdminCatalogController::class, 'destroyAmenity'])
            ->whereNumber('amenity');
        Route::get('identity-verifications', [VerificationController::class, 'identityIndex']);
        Route::post('identity-verifications/{verification}/review', [VerificationController::class, 'reviewIdentity'])
            ->whereNumber('verification');
        Route::post('identity-verifications/{verification}/revoke', [VerificationController::class, 'revokeIdentity'])
            ->whereNumber('verification');
        Route::get('identity-verifications/{verification}/documents/{side}', [VerificationController::class, 'identityDocument'])
            ->whereNumber('verification')
            ->whereIn('side', ['front', 'back']);
        Route::get('properties', [AdminPropertyController::class, 'index']);
        Route::get('properties/{property}', [AdminPropertyController::class, 'show'])->whereNumber('property');
        Route::get('properties/{property}/verifications', [VerificationController::class, 'propertyVerification'])
            ->whereNumber('property');
        Route::get('property-verifications/{verification}/document', [VerificationController::class, 'propertyDocument'])
            ->whereNumber('verification');
        Route::post('properties/{property}/review', [AdminPropertyController::class, 'review'])
            ->whereNumber('property');
        Route::post('properties/{property}/suspend', [AdminPropertyController::class, 'suspend'])
            ->whereNumber('property');
        Route::post('properties/{property}/restore', [AdminPropertyController::class, 'restore'])
            ->whereNumber('property');
    });
});
