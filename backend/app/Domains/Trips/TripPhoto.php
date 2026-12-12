<?php

namespace App\Domains\Trips;

/**
 * The two single photos of a trip, by the name in the URL: the large photo at the top of the page and the photo on
 * the card in lists.
 */
enum TripPhoto: string
{
    case Hero = 'kop';
    case Card = 'kaart';

    /** The column that holds the library id. */
    public function column(): string
    {
        return match ($this) {
            self::Hero => 'hero_media_id',
            self::Card => 'card_media_id',
        };
    }
}
