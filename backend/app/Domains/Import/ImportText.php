<?php

namespace App\Domains\Import;

use Illuminate\Support\Str;

/**
 * Small text helpers for reading the pages of the old WordPress site: one clean line, amounts, Dutch dates, the
 * address in a CSS background and the slug or path of an address.
 */
final class ImportText
{
    /** One line without double spaces or non-breaking spaces. */
    public static function line(?string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', (string) $text)));
    }

    /** An amount like "€1.849,-" or "€ 799,50" in cents, or null without a number. */
    public static function cents(?string $text): ?int
    {
        if (preg_match('/(\d[\d.]*)(?:,(\d{2}|-))?/', (string) preg_replace('/\s/u', '', (string) $text), $match) !== 1) {
            return null;
        }
        $euros = (int) str_replace('.', '', $match[1]);
        $cents = isset($match[2]) && $match[2] !== '-' ? (int) $match[2] : 0;

        return $euros * 100 + $cents;
    }

    /** A date "dd-mm-yyyy" (or with slashes) as "yyyy-mm-dd", or null when there is no valid date. */
    public static function date(?string $text): ?string
    {
        if (preg_match('/(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})/', (string) $text, $match) !== 1) {
            return null;
        }
        [, $day, $month, $year] = $match;

        return checkdate((int) $month, (int) $day, (int) $year)
            ? sprintf('%04d-%02d-%02d', (int) $year, (int) $month, (int) $day)
            : null;
    }

    /** The address in `background-image: url(...)`, or null. */
    public static function backgroundUrl(?string $style): ?string
    {
        return preg_match('/url\(\s*[\'"]?([^\'")]+)[\'"]?\s*\)/', (string) $style, $match) === 1 ? trim($match[1]) : null;
    }

    /** The last path segment of an address, decoded (the slug of a trip, guide or category). */
    public static function lastSegment(string $url): string
    {
        $segments = array_values(array_filter(explode('/', (string) parse_url($url, PHP_URL_PATH)), fn (string $part): bool => $part !== ''));

        return $segments === [] ? '' : rawurldecode($segments[array_key_last($segments)]);
    }

    /** The path of an address with a slash at both ends, decoded. */
    public static function path(string $url): string
    {
        $path = rawurldecode((string) parse_url($url, PHP_URL_PATH));
        $path = '/'.trim($path, '/').'/';

        return $path === '//' ? '/' : $path;
    }

    /** A slug in the shape the new tables demand (lower case, digits and single hyphens). */
    public static function slug(string $slug): string
    {
        return Str::slug($slug);
    }

    /** Plain text of HTML, shortened on a word to at most $length characters (with " …" when cut). */
    public static function summary(string $html, int $length = 220): string
    {
        $text = self::line(html_entity_decode(strip_tags((string) preg_replace('/<(br|\/p|\/li|\/h\d)\b[^>]*>/i', ' ', $html)), ENT_QUOTES | ENT_HTML5));
        $text = trim((string) preg_replace('/\[[^\]]{0,40}\]\s*/u', '', $text));
        if (mb_strlen($text) <= $length) {
            return $text;
        }

        return rtrim((string) preg_replace('/\s+\S*$/u', '', mb_substr($text, 0, $length))).' …';
    }
}
