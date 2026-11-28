<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    public const HOME = '/home';

    public function boot(): void
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    protected function configureRateLimiting(): void
    {
        // The plan's general budget: 120 requests a minute for each account.
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        // Sign-in is limited per address and identifier on top of the account
        // lock, so guessing across many accounts from one place is slowed too.
        RateLimiter::for('login', function (Request $request) {
            $identifier = strtolower(trim((string) ($request->input('identifier') ?? $request->input('email') ?? '')));

            return Limit::perMinute(10)->by($request->ip().'|'.$identifier);
        });

        // A code sent by e-mail: a handful an hour for each address.
        RateLimiter::for('password-reset', function (Request $request) {
            return Limit::perHour(5)->by($request->ip().'|'.strtolower(trim((string) $request->input('email', ''))));
        });
    }
}
