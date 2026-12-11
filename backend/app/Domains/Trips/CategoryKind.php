<?php

namespace App\Domains\Trips;

/**
 * The kind of a trip category: a travel type, a destination (country or region) or something else.
 */
enum CategoryKind: string
{
    case Type = 'type';
    case Destination = 'bestemming';
    case Other = 'overig';

    public function label(): string
    {
        return match ($this) {
            self::Type => 'Reistype',
            self::Destination => 'Land',
            self::Other => 'Overig',
        };
    }
}
