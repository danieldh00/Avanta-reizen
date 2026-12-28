<?php

namespace App\Domains\Bookings;

use App\Domains\Persons\PersonErased;

/**
 * Listener: when a person is erased, their bookings keep only what the administration needs (trip, status, dates,
 * amounts). Free texts that may hold names go: travel companions, driver note, cancel reason, history notes and the
 * descriptions of charges. A booking for a trip that has not ended is cancelled first (office confirmed that), so its
 * place is free again and the history says so.
 */
final class AnonymiseBookingsOnErase
{
    public function handle(PersonErased $event): void
    {
        $bookings = Booking::query()->where('person_id', $event->personId);
        $this->cancelOngoing($event->personId);
        (clone $bookings)->update([
            'travel_with' => '', 'driver_when' => '', 'cancel_reason' => '',
            'anonymized_at' => now(), 'updated_at' => now(),
        ]);
        $ids = (clone $bookings)->select('id');
        BookingEvent::query()->whereIn('booking_id', $ids)->where('note', '!=', '')->update(['note' => '']);
        BookingCharge::query()->whereIn('booking_id', $ids)->where('description', '!=', '')->update(['description' => '']);
    }

    private function cancelOngoing(string $personId): void
    {
        $ongoing = BookingEnd::query()->where('b.person_id', $personId)->where('b.status', '!=', BookingStatus::Cancelled->value)
            ->whereRaw(BookingEnd::SQL.' >= ?::date', [now('Europe/Amsterdam')->format('Y-m-d')])->select('b.id');
        foreach (Booking::query()->whereIn('id', $ongoing)->orderBy('id')->lockForUpdate()->get() as $booking) {
            $from = $booking->status;
            $booking->status = BookingStatus::Cancelled;
            $booking->cancelled_at = $booking->status_changed_at = now()->toImmutable();
            $booking->save();
            $booking->events()->create(['from_status' => $from, 'to_status' => BookingStatus::Cancelled, 'note' => '']);
        }
    }
}
