<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Two limits: per email (stops guessing one account from many IPs) and per IP (stops one client spraying many emails).
        RateLimiter::for('login', function (Request $request) {
            // Only strings are normalised: an array or missing email must reach validation, not crash here.
            $email = $request->input('email');

            return [
                Limit::perMinute(5)->by('login-email:'.(is_string($email) ? strtolower($email) : '')),
                Limit::perMinute(5)->by('login-ip:'.$request->ip()),
            ];
        });
    }
}
