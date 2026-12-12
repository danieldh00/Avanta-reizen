<?php

namespace App\Domains\PublicSite;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * A short cache for the answers of the public API: a page view of the site asks the same lists many times, while a
 * change in the CRM may show up a minute later. Keys are built from the endpoint and its normalised input only.
 */
final class PublicCache
{
    /** Seconds an answer is reused. */
    public const SECONDS = 60;

    /**
     * @template T
     *
     * @param  array<string, mixed>  $input
     * @param  Closure(): T  $load
     * @return T
     */
    public function remember(string $endpoint, array $input, Closure $load): mixed
    {
        ksort($input);

        // The value goes in a wrapper: Cache::remember does not keep a bare null, so an unknown slug (a 404) would ask
        // the database again on every call, which old links and scanners would use to get around the cache.
        $wrapped = Cache::remember(
            'public:'.$endpoint.':'.hash('sha256', (string) json_encode($input)),
            self::SECONDS,
            fn (): array => ['value' => $load()],
        );

        return $wrapped['value'];
    }
}
