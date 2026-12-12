<?php

namespace App\Domains\System;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * System routes: status of the API and error reports from the SPA.
 */
class SystemServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // A broken screen can throw in a loop: a few reports per minute per user are enough to see it.
        RateLimiter::for('client-errors', function (Request $request): array {
            $id = $request->user()?->getAuthIdentifier();
            $key = is_string($id) ? 'user:'.$id : 'ip:'.$request->ip();

            return [Limit::perMinute(10)->by('minute|'.$key), Limit::perDay(200)->by('day|'.$key)];
        });
    }
}
