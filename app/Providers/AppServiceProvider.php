<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        Schedule::command('baytak:process-bookings')->everyMinute()->withoutOverlapping();

        RateLimiter::for('api', function (Request $request) {
            $user = $request->user();

            return Limit::perMinute(60)->by($user ? 'user:'.$user->id : 'ip:'.$request->ip());
        });

        RateLimiter::for('registration', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('auth-sensitive', function (Request $request) {
            $limits = [Limit::perMinute(20)->by('ip:'.$request->ip())];
            $email = $request->input('email');

            if (is_string($email) && trim($email) !== '' && strlen($email) <= 1024) {
                $limits[] = Limit::perMinute(10)->by('email:'.hash('sha256', Str::lower(trim($email))));
            }

            return $limits;
        });
    }
}
