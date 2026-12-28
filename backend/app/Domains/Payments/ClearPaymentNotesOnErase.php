<?php

namespace App\Domains\Payments;

use App\Domains\Bookings\Booking;
use App\Domains\Persons\PersonErased;

/**
 * Listener: when a person is erased, the free notes with their payments go ("Overgemaakt door …"). Amounts, dates and
 * methods stay for the books.
 */
final class ClearPaymentNotesOnErase
{
    public function handle(PersonErased $event): void
    {
        Payment::query()->whereIn('booking_id', Booking::query()->where('person_id', $event->personId)->select('id'))
            ->where('note', '!=', '')->update(['note' => '']);
    }
}
