<?php

namespace App\Domains\Bookings;

/**
 * Kind of expected amount on a booking (CHECK booking_charges_kind_known). The first three are added when booking;
 * office adds the others with the payments (2.B6).
 */
enum ChargeKind: string
{
    case TripPrice = 'reissom';
    case BookingFee = 'boekingskosten';
    case Guarantee = 'sgr';
    case Discount = 'korting';
    case Cancellation = 'annulering';
    case Other = 'overig';

    /** SGR guarantee per booking, in cents. */
    public const GUARANTEE_CENTS = 500;

    /** Booking fee, only when paying a deposit first, in cents. */
    public const BOOKING_FEE_CENTS = 1500;

    public function label(): string
    {
        return match ($this) {
            self::TripPrice => 'Reissom',
            self::BookingFee => 'Boekingskosten',
            self::Guarantee => 'SGR-garantie',
            self::Discount => 'Korting',
            self::Cancellation => 'Annuleringskosten',
            self::Other => 'Overig',
        };
    }
}
