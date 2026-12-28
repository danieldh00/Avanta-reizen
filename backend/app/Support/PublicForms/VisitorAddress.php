<?php

namespace App\Support\PublicForms;

use App\Support\Http\LimitKey;
use Illuminate\Http\Request;

/**
 * The address of the visitor behind a public form. The server-rendered public site posts forms to the API on the
 * visitor's behalf; only with the shared site token (config services.public_site, compared in constant time) does the
 * API take the address from the header X-Avanta-Visitor-Ip. Anyone else gets their own connecting address, so the
 * header cannot be used to dodge a limit.
 */
final class VisitorAddress
{
    public const TOKEN_HEADER = 'X-Avanta-Site-Token';

    public const ADDRESS_HEADER = 'X-Avanta-Visitor-Ip';

    /** Whether the request carries the shared site token (the server-rendered public site itself). */
    public static function isSite(Request $request): bool
    {
        $expected = self::siteToken();
        $given = $request->header(self::TOKEN_HEADER);

        return $expected !== '' && is_string($given) && hash_equals($expected, $given);
    }

    public static function of(Request $request): string
    {
        $own = (string) $request->ip();
        if (! self::isSite($request)) {
            return $own;
        }
        $visitor = trim((string) $request->header(self::ADDRESS_HEADER));

        return filter_var($visitor, FILTER_VALIDATE_IP) === false ? $own : $visitor;
    }

    /** The same address as a key for a rate limit: an IPv6 visitor counts per /64. */
    public static function limitKey(Request $request): string
    {
        return LimitKey::network(self::of($request));
    }

    /** The shared token: the environment variable first, then the secret file; '' when not set. */
    private static function siteToken(): string
    {
        $token = config('services.public_site.token');
        if (is_string($token) && trim($token) !== '') {
            return trim($token);
        }
        $file = config('services.public_site.token_file');
        if (! is_string($file) || $file === '' || ! is_readable($file)) {
            return '';
        }

        return trim((string) file_get_contents($file));
    }
}
