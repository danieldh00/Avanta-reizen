<?php

namespace App\Domains\Persons;

/**
 * The binding of OngoingBookings until the bookings domain exists: nobody has a booking in the new stack yet.
 */
final class NoBookingsYet implements OngoingBookings
{
    public function exist(string $personId): bool
    {
        return false;
    }
}
