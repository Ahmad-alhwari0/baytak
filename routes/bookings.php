<?php

use App\Http\Controllers\Api\V1\BookingController;
use App\Http\Controllers\Api\V1\BookingSettingsController;
use App\Http\Controllers\Api\V1\DiscountController;
use App\Http\Middleware\AuditMutation;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('properties/{property}/calendar', [BookingController::class, 'calendar'])->whereNumber('property');
    Route::get('properties/{property}/availability', [BookingController::class, 'availability'])
        ->whereNumber('property');
    Route::middleware(['auth:sanctum', EnsureActiveAccount::class, AuditMutation::class])->group(function () {
        Route::middleware(EnsureRole::class . ':seeker')->group(function () {
            Route::get('bookings', [BookingController::class, 'index']);
            Route::post('bookings', [BookingController::class, 'store']);
            Route::get('bookings/{booking}', [BookingController::class, 'show'])->whereNumber('booking');
            Route::post('bookings/{booking}/pay', [BookingController::class, 'pay'])->whereNumber('booking');
            Route::post('bookings/{booking}/cancel', [BookingController::class, 'cancel'])->whereNumber('booking');
            Route::get('bookings/{booking}/payments', [BookingController::class, 'payments'])
                ->whereNumber('booking');
        });
        Route::prefix('owner')->middleware(EnsureRole::class . ':owner')->group(function () {
            Route::get('bookings', [BookingController::class, 'index']);
            Route::get('bookings/{booking}', [BookingController::class, 'show'])->whereNumber('booking');
            Route::post('bookings/{booking}/decision', [BookingController::class, 'decide'])
                ->whereNumber('booking');
            Route::post('bookings/{booking}/cancel', [BookingController::class, 'cancel'])->whereNumber('booking');
            Route::get('bookings/{booking}/payments', [BookingController::class, 'payments'])
                ->whereNumber('booking');
            Route::get('payouts', [BookingController::class, 'payouts']);
            Route::get('properties/{property}/availability-blocks', [BookingController::class, 'blocks'])
                ->whereNumber('property');
            Route::post('properties/{property}/availability-blocks', [BookingController::class, 'addBlock'])
                ->whereNumber('property');
            Route::delete('properties/{property}/availability-blocks/{block}', [BookingController::class, 'deleteBlock'])
                ->whereNumber(['property', 'block']);
        });
        Route::prefix('admin')->middleware(EnsureRole::class . ':admin')->group(function () {
            Route::get('bookings', [BookingController::class, 'index']);
            Route::get('bookings/{booking}', [BookingController::class, 'show'])->whereNumber('booking');
            Route::post('bookings/{booking}/review-cancellation', [BookingController::class, 'reviewCancellation'])
                ->whereNumber('booking');
            Route::get('bookings/{booking}/payments', [BookingController::class, 'payments'])
                ->whereNumber('booking');
            Route::get('payouts', [BookingController::class, 'payouts']);
            Route::get('settings/booking', [BookingSettingsController::class, 'show']);
            Route::patch('settings/booking', [BookingSettingsController::class, 'update']);
        });
        foreach (['owner', 'admin'] as $role) {
            Route::prefix($role)->middleware(EnsureRole::class . ':' . $role)->group(function () {
                Route::get('discounts', [DiscountController::class, 'index']);
                Route::post('discounts', [DiscountController::class, 'store']);
                Route::get('discounts/{discount}', [DiscountController::class, 'show'])->whereNumber('discount');
                Route::patch('discounts/{discount}', [DiscountController::class, 'update'])
                    ->whereNumber('discount');
                Route::delete('discounts/{discount}', [DiscountController::class, 'destroy'])
                    ->whereNumber('discount');
            });
        }
    });
});
