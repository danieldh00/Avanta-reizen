<?php

namespace App\Domains\Payments;

use App\Domains\Seo\SeoSettings;
use App\Domains\Settings\SettingsService;
use App\Support\Vault\Vault;

/**
 * The fixed, unguessable payment link of a booking: <booking id>.<token>, where the token is an HMAC of the id under a
 * key derived from the master key (purpose 'betaallink'). Links from before a key rotation stay valid through the
 * previous keys. The link is only a bearer token for paying the open amount; it shows the reference, trip, term and
 * amount, never a name or address.
 */
final class PayLink
{
    public const TOKEN_LENGTH = 22;

    private const PURPOSE = 'betaallink';

    private const PATTERN = '/^([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})\.([A-Za-z0-9_-]{22})$/';

    public function __construct(
        private readonly Vault $vault,
        private readonly SettingsService $settings,
    ) {}

    public function tokenFor(string $bookingId): string
    {
        return self::token($this->vault->deriveKey(self::PURPOSE), $bookingId);
    }

    /** The part of the path after /betalen/. */
    public function pathPart(string $bookingId): string
    {
        return $bookingId.'.'.$this->tokenFor($bookingId);
    }

    /** The booking id of a link, or null when the link is wrong. Compares in constant time against every key. */
    public function bookingIdFrom(string $link): ?string
    {
        if (preg_match(self::PATTERN, $link, $match) !== 1) {
            return null;
        }
        [, $bookingId, $given] = $match;
        $valid = false;
        foreach ([$this->vault->deriveKey(self::PURPOSE), ...$this->vault->previousDerivedKeys(self::PURPOSE)] as $key) {
            // Check every key, never stop at the first hit, so the time does not show which key fits.
            $valid = hash_equals(self::token($key, $bookingId), $given) || $valid;
        }

        return $valid ? $bookingId : null;
    }

    /** The https base address of the site, or '' when it is not an https address (Mollie needs it to call back). */
    public function baseUrl(): string
    {
        $value = rtrim((string) $this->settings->get(SeoSettings::SITE_URL), '/');

        return preg_match('#^https://[^\s/?\#]+$#', $value) === 1 ? $value : '';
    }

    private static function token(string $key, string $bookingId): string
    {
        return substr(rtrim(strtr(base64_encode(hash_hmac('sha256', 'aanmelding:'.$bookingId, $key, true)), '+/', '-_'), '='), 0, self::TOKEN_LENGTH);
    }
}
