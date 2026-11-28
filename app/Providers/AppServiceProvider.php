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
    public function register(): void {}

    public function boot(): void
    {
        Schedule::command('baytak:process-bookings')
            ->everyMinute()
            ->withoutOverlapping();

        Schedule::command('baytak:deliver-search-alerts')
            ->everyMinute()
            ->withoutOverlapping();

        RateLimiter::for(
            'ai-search',
            fn(Request $request) =>
            Limit::perMinute(5)->by('user:' . $request->user()->id)
        );

        RateLimiter::for(
            'chat-send',
            fn(Request $request) =>
            Limit::perMinute(15)->by('user:' . $request->user()->id)
        );

        RateLimiter::for('api', function (Request $request) {
            $user = $request->user();

            return Limit::perMinute(60)->by(
                $user ? 'user:' . $user->id : 'ip:' . $request->ip()
            );
        });

        RateLimiter::for('registration', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('auth-sensitive', function (Request $request) {
            $limits = [
                Limit::perMinute(20)->by('ip:' . $request->ip())
            ];

            $email = $request->input('email');

            if (
                is_string($email)
                && trim($email) !== ''
                && strlen($email) <= 1024
            ) {
                $limits[] = Limit::perMinute(10)->by(
                    'email:' . hash('sha256', Str::lower(trim($email)))
                );
            }

            return $limits;
        });

        RateLimiter::for('google-link', function (Request $request) {
            $email = $request->session()->get('google.identity.email');

            $limits = [
                Limit::perMinute(5)->by('ip:' . $request->ip())
            ];

            if (is_string($email) && $email !== '') {
                $limits[] = Limit::perMinute(5)->by(
                    'account:' . hash('sha256', Str::lower(trim($email)))
                );
            }

            return $limits;
        });
    }
}
