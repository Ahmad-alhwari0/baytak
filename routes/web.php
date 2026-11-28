<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\GoogleAuthController;

Route::get('/', function () {
    return view('welcome');
});
Route::prefix('auth/google')
    ->middleware('throttle:auth-sensitive')
    ->group(function () {
        Route::get('/redirect', [
            GoogleAuthController::class,
            'redirect'
        ])->name('google.redirect');

        Route::get('/callback', [
            GoogleAuthController::class,
            'callback'
        ])->name('google.callback');

        Route::get('/session', [
            GoogleAuthController::class,
            'session'
        ])->name('google.session');

        Route::post('/register', [
            GoogleAuthController::class,
            'register'
        ]);

        Route::post('/verify', [
            GoogleAuthController::class,
            'verify'
        ])->block(10, 10);

        Route::post('/login', [
            GoogleAuthController::class,
            'login'
        ])->block(10, 10);

        Route::post('/link', [
            GoogleAuthController::class,
            'link'
        ])->middleware('throttle:google-link')
            ->block(10, 10);
    });
