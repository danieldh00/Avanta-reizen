<?php

namespace App\Domains\Bookings;

use App\Domains\Persons\PersonBookings;
use App\Domains\Trips\TripDirectory;
use Illuminate\Database\Query\Builder;

/**
 * PersonBookings for the persons domain: the last day per person and the trips two persons share.
 */
final class BookingsOfPersons implements PersonBookings
{
    public function __construct(private readonly TripDirectory $trips) {}

    public function lastDays(): Builder
    {
        return BookingEnd::query()->groupBy('b.person_id')->selectRaw('b.person_id, max('.BookingEnd::SQL.') AS end_date');
    }

    public function onSameTrip(string $personId, string $otherId): array
    {
        $perTrip = [];
        $bookings = Booking::query()->whereIn('person_id', [$personId, $otherId])->where('status', '!=', BookingStatus::Cancelled->value)
            ->whereNull('anonymized_at')->orderBy('created_at')->orderBy('id')->get(['id', 'person_id', 'trip_id', 'reference']);
        foreach ($bookings as $booking) {
            $perTrip[$booking->trip_id][] = $booking;
        }
        $shared = array_filter($perTrip, fn (array $list): bool => count(array_unique(array_map(fn (Booking $booking): string => $booking->person_id, $list))) === 2);
        $result = [];
        foreach ($this->trips->summariesFor(array_map(strval(...), array_keys($shared))) as $trip) {
            $result[] = [
                'title' => $trip['title'],
                'departure_date' => $trip['departure_date'],
                'bookings' => array_map(fn (Booking $booking): array => ['id' => $booking->id, 'reference' => $booking->reference], $shared[$trip['id']]),
            ];
        }

        return $result;
    }
}
