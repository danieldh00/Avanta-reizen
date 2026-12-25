<?php

namespace App\Domains\Pages;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Builds and checks the path of a page from its slug and the page above it. A path is `/` (the homepage) or
 * `/<slug>/` under another page's path. The first part may not be one the site uses itself (trips, blog, CRM, files),
 * nor the address of a blog post (posts live on `/<slug>/` too).
 */
final class PagePath
{
    public const SLUG_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/';

    /** Longest path. */
    public const MAX = 300;

    /** First parts of a path the site itself uses: a page there would never be shown. */
    private const RESERVED = ['app', 'api', 'api-media', 'sanctum', 'media', 'css', 'js', 'images', 'fonts', 'build', 'reis',
        'reis-categorie', 'reisleider', 'blog', 'tag', 'faq', 'faq-categorie', 'category', 'zoeken', 'aanmelden', 'account',
        'contact', 'sitemap-xml', 'robots-txt', 'llms-txt', 'wp-admin', 'wp-content', 'wp-json', 'feed',
        // Paths of the new CRM and the payment page (frontend/src/router, ops/web/spa-paths.conf).
        'nieuw', 'inloggen', 'wachtwoord-instellen', 'wachtwoord-herstellen', 'wachtwoord-vergeten', 'betalen', 'spa-assets', 'assets'];

    /**
     * The path for a slug under `$parentPath` (`/` = top level), or a ValidationException on `slug`.
     */
    public static function build(string $slug, string $parentPath): string
    {
        if (preg_match(self::SLUG_PATTERN, $slug) !== 1) {
            throw ValidationException::withMessages(['slug' => 'Gebruik alleen kleine letters, cijfers en streepjes.']);
        }
        $path = $parentPath.$slug.'/';
        if ($parentPath === Page::HOME && self::isReserved($slug)) {
            throw ValidationException::withMessages(['slug' => 'Dit adres gebruikt de site zelf. Kies een ander.']);
        }
        if ($parentPath === Page::HOME && DB::table('posts')->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['slug' => 'Op dit adres staat een blogbericht. Kies een ander.']);
        }
        if (strlen($path) > self::MAX) {
            throw ValidationException::withMessages(['slug' => 'Het adres wordt te lang.']);
        }

        return $path;
    }

    /**
     * Whether a first part of a path is used by the site itself.
     */
    public static function isReserved(string $slug): bool
    {
        return in_array($slug, self::RESERVED, true);
    }

    /**
     * The path of the page directly above, or `/` for a page on the top level.
     */
    public static function parentOf(string $path): string
    {
        if ($path === Page::HOME) {
            return Page::HOME;
        }
        $trimmed = rtrim($path, '/');

        return substr($trimmed, 0, (int) strrpos($trimmed, '/') + 1);
    }

    /**
     * The last part of a path (`''` for the homepage).
     */
    public static function slugOf(string $path): string
    {
        return substr(rtrim($path, '/'), strlen(self::parentOf($path)));
    }
}
