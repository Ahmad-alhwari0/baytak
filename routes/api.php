<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:registration');

        Route::middleware('throttle:auth-sensitive')->group(function () {
            Route::post('/verify-email', [AuthController::class, 'verifyEmail']);
            Route::post('/resend-otp', [AuthController::class, 'resendVerification']);
            Route::post('/login', [AuthController::class, 'login']);
            Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
            Route::post('/reset-password', [AuthController::class, 'resetPassword']);
        });

        Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    });

    Route::prefix('admin/auth')->middleware('throttle:auth-sensitive')->group(function () {
        Route::post('/login', [AuthController::class, 'adminLogin']);
        Route::post('/verify-otp', [AuthController::class, 'adminVerify']);
    });

    Route::middleware(['auth:sanctum', EnsureActiveAccount::class])->group(function () {
        Route::get('/user', [UserController::class, 'show']);
        Route::get('/admin/me', [UserController::class, 'show'])->middleware(EnsureRole::class.':admin');
    });
});

require __DIR__.'/properties.php';

require __DIR__.'/bookings.php';

require __DIR__.'/community.php';

require __DIR__.'/smart.php';
