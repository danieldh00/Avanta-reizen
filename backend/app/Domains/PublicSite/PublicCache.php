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

    /** Seconds a "not found" is reused: long enough to spare the database, short so scanners cannot fill the cache. */
    public const SECONDS_NOT_FOUND = 10;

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
        // `v2`: the value sits in a wrapper (a bare null is not kept by Cache::remember, so an unknown slug would ask
        // the database again on every call). A new key shape means old, unwrapped items are never read.
        $key = 'public:v2:'.$endpoint.':'.hash('sha256', (string) json_encode($input));
        $stored = Cache::get($key);
        if (is_array($stored) && array_key_exists('value', $stored)) {
            return $stored['value'];
        }
        $value = $load();
        Cache::put($key, ['value' => $value], $value === null ? self::SECONDS_NOT_FOUND : self::SECONDS);

        return $value;
    }

    /**
     * Like remember(), but a "not found" (null or an empty list) is never stored. For endpoints with free-form input (a path or slug typed by
     * a visitor): the number of cache items then follows the real content, not what a scanner makes up.
     *
     * @template T
     *
     * @param  array<string, mixed>  $input
     * @param  Closure(): T  $load
     * @return T
     */
    public function rememberFound(string $endpoint, array $input, Closure $load): mixed
    {
        ksort($input);
        $key = 'public:v2:'.$endpoint.':'.hash('sha256', (string) json_encode($input));
        $stored = Cache::get($key);
        if (is_array($stored) && array_key_exists('value', $stored)) {
            return $stored['value'];
        }
        $value = $load();
        if ($value !== null && $value !== []) {
            Cache::put($key, ['value' => $value], self::SECONDS);
        }

        return $value;
    }
}
