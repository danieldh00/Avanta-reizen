<?php

namespace App\Domains\PublicSite;

use App\Support\PublicForms\VisitorAddress;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * The public read API (/api/public/…) for the public site: travel offer, pages, blog and settings. Open without a
 * session, so every route has a limit per address.
 */
class PublicSiteServiceProvider extends ServiceProvider
{
    /** Requests per minute per visitor address on the public read API. */
    public const LIMIT_PER_MINUTE = 600;

    public function boot(): void
    {
        // Per visitor: the server-rendered site calls on behalf of its visitors and, with the shared site token, passes
        // each visitor's address (VisitorAddress), so a flood from one visitor is stopped without hitting the others.
        // Without the token the connecting address counts, so the header cannot be used to dodge the limit.
        RateLimiter::for('public', fn (Request $request): Limit => Limit::perMinute(self::LIMIT_PER_MINUTE)->by(VisitorAddress::limitKey($request)));
    }
}
