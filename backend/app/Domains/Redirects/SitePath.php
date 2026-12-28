<?php

namespace App\Domains\Redirects;

/**
 * One spelling per address of the public site, the same as the site asks for: percent-encoded (`/café/` becomes
 * `/caf%C3%A9/`), without a query string or fragment. Keep the rules equal to `normalizePath` in
 * `app/src/site/redirects.js`: a redirect saved in another spelling is never found.
 */
final class SitePath
{
    /** The site looks up no longer address than this (encoded), see MAX_PATH_LENGTH in redirects.js. */
    public const MAX_LENGTH = 300;

    /** Characters that stay as they are; the reserved ones also keep their code (`%2F` is not a slash). */
    private const RESERVED = ';/?:@&=+$,#';

    private const PLAIN = "A-Za-z0-9;\/?:@&=+$,#\-_.!~*'()";

    /** First parts of a path that never reach the redirects: the CRM and the API. */
    private const OWN_PREFIXES = ['/app/', '/api/'];

    /**
     * The path in its one spelling, or null when it is not a path of the site.
     */
    public static function normalize(string $value): ?string
    {
        $text = (string) preg_replace('/[?#].*$/s', '', trim($value));
        if (! str_starts_with($text, '/') || str_starts_with($text, '//') || preg_match('/[\\\\\s<>"]/', $text) === 1
            || preg_match('/%(?![0-9A-Fa-f]{2})/', $text) === 1) {
            return null;
        }
        $decoded = rawurldecode($text);
        if (! mb_check_encoding($decoded, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $decoded) === 1) {
            return null;
        }
        // Decode what needs no code, then encode everything outside the plain characters.
        $readable = (string) preg_replace_callback('/%[0-9A-Fa-f]{2}/', static function (array $match): string {
            $character = rawurldecode($match[0]);

            return $character === '%' || str_contains(self::RESERVED, $character) ? strtoupper($match[0]) : $character;
        }, $text);

        return (string) preg_replace_callback('/%[0-9A-F]{2}|[^'.self::PLAIN.']/', static fn (array $match): string => strlen($match[0]) === 3 ? $match[0] : rawurlencode($match[0]), $readable);
    }

    /**
     * The same address with and without a slash at the end: the site tries both.
     *
     * @return list<string>
     */
    public static function variants(string $path): array
    {
        $bare = rtrim((string) preg_replace('/[?#].*$/s', '', $path), '/');

        return $bare === '' ? ['/'] : [$bare.'/', $bare];
    }

    /**
     * Whether a redirect from this path can never work: the homepage, the CRM and the API answer by themselves.
     */
    public static function isOwnAddress(string $path): bool
    {
        $lower = strtolower(rtrim($path, '/')).'/';

        return $lower === '/' || array_any(self::OWN_PREFIXES, static fn (string $prefix): bool => str_starts_with($lower, $prefix));
    }
}
