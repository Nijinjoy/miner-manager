<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Pool changes: 10/minute and 50/day per user (plus a per-IP cap).
        // A stolen session can't silently flip a whole farm to an attacker's pool in one burst.
        RateLimiter::for('pool-update', function (Request $request) {
            return [
                Limit::perMinute(10)->by('pool-min:'.$request->user()?->id),
                Limit::perDay(50)->by('pool-day:'.$request->user()?->id),
                Limit::perMinute(30)->by('pool-ip:'.$request->ip()),
            ];
        });

        // Login & 2FA: 5 tries/minute per email+IP, to slow brute force on passwords and 6-digit codes.
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip());
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by(($request->session()->get('login.id') ?? 'guest').'|'.$request->ip());
        });

        RateLimiter::for('avatar', fn (Request $request) => Limit::perMinute(5)->by('avatar:'.$request->user()?->id));
    }
}
