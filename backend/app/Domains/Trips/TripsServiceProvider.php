<?php

namespace App\Domains\Trips;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Trips domain: throttle for the screens of travel types, countries and (later) trips and guides.
 */
class TripsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('trips', function (Request $request): Limit {
            $id = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(120)->by(is_string($id) ? $id : (string) $request->ip());
        });
    }
}
