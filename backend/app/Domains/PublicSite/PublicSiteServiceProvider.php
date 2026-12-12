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
    /** Requests per minute per address on the public read API. */
    public const LIMIT_PER_MINUTE = 6000;

    public function boot(): void
    {
        // Generous: the public site (Node, server to server) calls several endpoints per page view and all visitors
        // share its address, so the limit is only a guard against a runaway client; the answers are cached 60 s.
        RateLimiter::for('public', fn (Request $request): Limit => Limit::perMinute(self::LIMIT_PER_MINUTE)->by((string) $request->ip()));
    }
}
