<?php

namespace App\Domains\Bookings;

/**
 * @phpstan-type BookingRow array{id: string, person_id: string, reference: string, status: BookingStatus, created_at: \DateTimeInterface, travel_with: string, earlier_trip: bool, credit_card: bool, driver_interest: bool, driver_before: bool, driver_when: string, payment_choice: string}
 *
 * Read-only overview of bookings for other domains (participant lists, dashboard, infobrief): chosen fields only,
 * never the model. Cancelled bookings are never part of a departure's participants.
 */
final class BookingDirectory
{
    /**
     * The number of active (not cancelled) bookings per trip, for trips that have any.
     *
     * @param  list<string>|null  $tripIds  only these trips; null = every trip
     * @return array<string, int> trip id => count
     */
    public function activeCounts(?array $tripIds = null, int $limit = 300): array
    {
        if ($tripIds === []) {
            return [];
        }
        $query = Booking::query()->toBase()->where('status', '!=', BookingStatus::Cancelled->value)
            ->whereNull('anonymized_at')
            ->selectRaw('trip_id, count(*) AS total')->groupBy('trip_id')->limit($limit);
        if ($tripIds !== null) {
            $query->whereIn('trip_id', $tripIds);
        }
        $counts = [];
        foreach ($query->pluck('total', 'trip_id') as $tripId => $total) {
            $counts[(string) $tripId] = is_numeric($total) ? (int) $total : 0;
        }

        return $counts;
    }

    /**
     * The active bookings of one trip with the answers of the form, at most `$limit` (callers ask for one more than
     * they accept, to refuse an oversized list).
     *
     * @return list<BookingRow>
     */
    public function activeForTrip(string $tripId, int $limit): array
    {
        $rows = [];
        foreach (Booking::query()->where('trip_id', $tripId)->where('status', '!=', BookingStatus::Cancelled->value)
            ->whereNull('anonymized_at')->orderBy('created_at')->orderBy('id')->limit($limit)->get() as $booking) {
            $rows[] = [
                'id' => $booking->id,
                'person_id' => $booking->person_id,
                'reference' => $booking->reference,
                'status' => $booking->status,
                'created_at' => $booking->created_at,
                'travel_with' => $booking->travel_with,
                'earlier_trip' => $booking->earlier_trip,
                'credit_card' => $booking->credit_card,
                'driver_interest' => $booking->driver_interest,
                'driver_before' => $booking->driver_before,
                'driver_when' => $booking->driver_when,
                'payment_choice' => $booking->payment_choice,
            ];
        }

        return $rows;
    }
}
