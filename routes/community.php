<?php

use App\Http\Controllers\Api\V1\AdminUserController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\FavoriteController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('properties/{property}/reviews', [ReviewController::class, 'index'])->whereNumber('property');
    Route::middleware(['auth:sanctum', EnsureActiveAccount::class])->group(function () {
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::patch('notifications/read-all', [NotificationController::class, 'readAll']);
        Route::patch('notifications/{notification}/read', [NotificationController::class, 'read'])
            ->whereUuid('notification');
        Route::delete('notifications/{notification}', [NotificationController::class, 'destroy'])
            ->whereUuid('notification');
        Route::middleware(EnsureRole::class . ':seeker')->group(function () {
            Route::get('favorites', [FavoriteController::class, 'index']);
            Route::put('favorites/{property}', [FavoriteController::class, 'store'])->whereNumber('property');
            Route::delete('favorites/{property}', [FavoriteController::class, 'destroy'])->whereNumber('property');
            Route::get('reviews', [ReviewController::class, 'mine']);
            Route::post('bookings/{booking}/review', [ReviewController::class, 'store'])->whereNumber('booking');
            Route::patch('reviews/{review}', [ReviewController::class, 'update'])->whereNumber('review');
            Route::delete('reviews/{review}', [ReviewController::class, 'destroy'])->whereNumber('review');
        });
        Route::prefix('owner')->middleware(EnsureRole::class . ':owner')->group(function () {
            Route::get('dashboard', [DashboardController::class, 'show']);
            Route::get('reviews', [ReviewController::class, 'mine']);
            Route::put('reviews/{review}/reply', [ReviewController::class, 'reply'])->whereNumber('review');
        });
        Route::prefix('admin')->middleware(EnsureRole::class . ':admin')->group(function () {
            Route::get('dashboard', [DashboardController::class, 'show']);
            Route::get('users', [AdminUserController::class, 'index']);
            Route::get('users/{user}', [AdminUserController::class, 'show'])->whereNumber('user');
            Route::patch('users/{user}/status', [AdminUserController::class, 'status'])->whereNumber('user');
            Route::get('reviews', [ReviewController::class, 'adminIndex']);
            Route::post('reviews/{review}/moderate', [ReviewController::class, 'moderate'])->whereNumber('review');
            Route::get('audit-logs', [DashboardController::class, 'audit']);
            Route::get('payments', [DashboardController::class, 'payments']);
        });
    });
});
