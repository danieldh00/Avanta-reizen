<?php

namespace App\Domains\PublicSite;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * The public read API (/api/public/…) for the public site: travel offer now, pages and blog later. Open without a
 * session, so every route has a limit per address.
 */
class PublicSiteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Generous: the public site calls several endpoints per page view; the answers are cached.
        RateLimiter::for('public', fn (Request $request): Limit => Limit::perMinute(600)->by((string) $request->ip()));
    }
}
