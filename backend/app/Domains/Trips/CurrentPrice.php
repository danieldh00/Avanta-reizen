<?php

namespace App\Domains\Trips;

/**
 * The price that counts today. Once the last day of an offer has passed, the old price applies again by itself and the
 * offer is gone (decision of the owner, 28-12-2026). Without an old price only the offer text disappears. The site, the
 * booking form and bookings entered by office all use this rule; the CRM shows the fields as entered.
 * The same rule for the site on its own database: `app/src/trips/current-price.js`.
 */
final class CurrentPrice
{
    /**
     * @param  string|null  $offerUntil  the last day of the offer (Y-m-d)
     * @return array{price_cents: int|null, old_price_cents: int|null, offer_until: string|null}
     */
    public static function of(?int $price, ?int $oldPrice, ?string $offerUntil): array
    {
        if ($offerUntil === null || substr($offerUntil, 0, 10) >= now('Europe/Amsterdam')->toDateString()) {
            return ['price_cents' => $price, 'old_price_cents' => $oldPrice, 'offer_until' => $offerUntil];
        }

        return ['price_cents' => $oldPrice ?? $price, 'old_price_cents' => null, 'offer_until' => null];
    }
}
