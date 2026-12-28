<?php

namespace App\Domains\Bookings;

/**
 * Office confirmed a booking. Dispatched inside the transaction of the status change with the locked booking, so a
 * listener (Payments) can move the booking along when it was already paid.
 */
final readonly class BookingConfirmed
{
    public function __construct(public Booking $booking, public string $actorId) {}
}
