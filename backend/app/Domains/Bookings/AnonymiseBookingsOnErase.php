<?php

namespace App\Domains\Bookings;

use App\Domains\Persons\PersonErased;

/**
 * Listener: when a person is erased, their bookings keep only what the administration needs (trip, status, dates,
 * amounts). Free texts that may hold names go: travel companions, driver note, cancel reason, history notes and the
 * descriptions of charges.
 */
final class AnonymiseBookingsOnErase
{
    public function handle(PersonErased $event): void
    {
        $bookings = Booking::query()->where('person_id', $event->personId);
        (clone $bookings)->update([
            'travel_with' => '', 'driver_when' => '', 'cancel_reason' => '',
            'anonymized_at' => now(), 'updated_at' => now(),
        ]);
        $ids = (clone $bookings)->select('id');
        BookingEvent::query()->whereIn('booking_id', $ids)->where('note', '!=', '')->update(['note' => '']);
        BookingCharge::query()->whereIn('booking_id', $ids)->where('description', '!=', '')->update(['description' => '']);
    }
}
