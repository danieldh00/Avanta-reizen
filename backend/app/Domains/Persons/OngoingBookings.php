<?php

namespace App\Domains\Persons;

/**
 * Whether a person still has a booking for a trip that has not ended. Erasing such a person needs an explicit
 * choice, because office can no longer reach the traveller. Bookings (2.B3) binds the real check; until then no
 * person has bookings in the new stack.
 */
interface OngoingBookings
{
    public function exist(string $personId): bool;
}
