<?php

use Illuminate\Support\Facades\Route;
use App\Http\Middleware\SetLocale;
use App\Http\Controllers\Api\V1\GoogleAuthController;

// Blade pages are the interface. The existing APIs enforce authentication and roles.
Route::middleware(SetLocale::class)->group(function () {
    Route::view('/', 'welcome')->name('home');
    Route::view('/discover', 'marketplace.discover')->name('ui.discover');
    Route::view('/properties/{property}', 'marketplace.property')
        ->whereNumber('property')->name('ui.property');
    Route::view('/bookings', 'marketplace.bookings')->name('ui.bookings');
    Route::view('/bookings/{booking}', 'marketplace.bookings')
        ->whereNumber('booking')->name('ui.booking');
    Route::redirect('/seeker', '/bookings')->name('ui.seeker');
    Route::view('/favorites', 'marketplace.seeker', ['section' => 'favorites'])->name('ui.favorites');
    Route::view('/saved-searches', 'marketplace.seeker', ['section' => 'saved'])->name('ui.saved');
    Route::view('/ai-search', 'marketplace.seeker', ['section' => 'ai'])->name('ui.ai');
    Route::view('/notifications', 'marketplace.seeker', ['section' => 'notifications'])->name('ui.notifications');
    Route::view('/reviews', 'marketplace.seeker', ['section' => 'reviews'])->name('ui.reviews');
    Route::prefix('owner')->group(function () {
        Route::view('/', 'owner.dashboard', ['section' => 'overview'])->name('ui.owner');
        Route::view('/properties', 'owner.dashboard', ['section' => 'properties'])->name('ui.owner.properties');
        Route::view('/properties/new', 'owner.dashboard', ['section' => 'property'])->name('ui.owner.new');
        Route::view('/properties/{property}', 'owner.dashboard', ['section' => 'property'])->whereNumber('property')->name('ui.owner.property');
        Route::view('/verification', 'owner.dashboard', ['section' => 'verification'])->name('ui.owner.verification');
        Route::view('/bookings', 'owner.dashboard', ['section' => 'bookings'])->name('ui.owner.bookings');
        Route::view('/bookings/{booking}', 'owner.dashboard', ['section' => 'bookings'])->whereNumber('booking')->name('ui.owner.booking');
        Route::view('/payouts', 'owner.dashboard', ['section' => 'payouts'])->name('ui.owner.payouts');
        Route::view('/discounts', 'owner.dashboard', ['section' => 'discounts'])->name('ui.owner.discounts');
        Route::view('/reviews', 'owner.dashboard', ['section' => 'reviews'])->name('ui.owner.reviews');
    });
    Route::prefix('admin')->group(function () {
        Route::view('/', 'admin.dashboard', ['section' => 'overview'])->name('ui.admin');
        foreach (['users', 'identity-verifications', 'properties', 'bookings', 'payments', 'payouts', 'discounts', 'reviews', 'locations', 'amenities', 'settings', 'moderation-logs', 'conversations', 'audit-logs'] as $section) {
            Route::view('/'.$section, 'admin.dashboard', ['section' => $section])->name('ui.admin.'.$section);
        }
        Route::view('/properties/{property}', 'admin.dashboard', ['section' => 'properties'])->whereNumber('property')->name('ui.admin.property');
        Route::view('/bookings/{booking}', 'admin.dashboard', ['section' => 'bookings'])->whereNumber('booking')->name('ui.admin.booking');
    });
    Route::view('/login', 'auth.login')->name('login');
    Route::view('/register', 'auth.register')->name('ui.register');
    Route::view('/forgot-password', 'auth.forgot-password')->name('ui.forgot');
    Route::view('/admin/login', 'auth.admin-login')->name('ui.admin.login');
    Route::view('/google/continue', 'auth.google')->name('ui.google');
    Route::view('/account', 'profile.show', ['profileRole' => null])->name('ui.account');
    foreach (['seeker', 'owner', 'admin'] as $role) {
        Route::view('/'.$role.'/profile', 'profile.show', ['profileRole' => $role])->name('ui.'.$role.'.profile');
    }
    Route::view('/messages/{conversation?}', 'marketplace.chat')
        ->whereNumber('conversation')->name('ui.messages');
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
        ])->block(10, 10);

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
