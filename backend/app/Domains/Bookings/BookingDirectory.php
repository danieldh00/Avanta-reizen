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
     * The number of active (not cancelled, not anonymised) bookings per trip, for trips that have any. The one count of
     * occupied places: the booking form, the list of bookable trips and the participant lists all use it.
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
            ->selectRaw('trip_id, count(*) AS total')->groupBy('trip_id')->orderByRaw('max(created_at) desc')->limit($limit);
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
     * SQL for the seats taken on the trip in `$tripColumn`, for a query of another domain: the same count
     * as activeCounts() (not cancelled, not anonymised).
     *
     * @param  literal-string  $tripColumn
     * @return literal-string
     */
    public static function seatsTakenSql(string $tripColumn): string
    {
        return '(SELECT count(*) FROM bookings AS seats WHERE seats.trip_id = '.$tripColumn." AND seats.status <> 'geannuleerd' AND seats.anonymized_at IS NULL)";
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

    /** The number of bookings with this status (for the overview). */
    public function countWithStatus(BookingStatus $status): int
    {
        return Booking::query()->where('status', $status->value)->count();
    }

    /**
     * The latest changes to bookings (status changes and notes), newest first.
     *
     * @return list<array{booking_id: string, reference: string, from_status: BookingStatus|null, to_status: BookingStatus|null, actor_id: string|null, created_at: \DateTimeInterface}>
     */
    public function recentEvents(int $limit): array
    {
        $rows = [];
        foreach (BookingEvent::query()->join('bookings', 'bookings.id', '=', 'booking_events.booking_id')
            ->orderByDesc('booking_events.created_at')->orderByDesc('booking_events.id')->limit($limit)
            ->get(['booking_events.booking_id', 'bookings.reference', 'booking_events.from_status', 'booking_events.to_status',
                'booking_events.actor_id', 'booking_events.created_at']) as $event) {
            $rows[] = [
                'booking_id' => $event->booking_id,
                'reference' => is_string($event->getAttribute('reference')) ? $event->getAttribute('reference') : '',
                'from_status' => $event->from_status,
                'to_status' => $event->to_status,
                'actor_id' => $event->actor_id,
                'created_at' => $event->created_at,
            ];
        }

        return $rows;
    }

    /**
     * The bookings an infobrief goes to: not cancelled, not anonymised, status "nieuw" only when asked for (nobody
     * has checked that address yet). At most `$limit`; callers ask for one more than they accept.
     *
     * @return list<array{id: string, person_id: string}>
     */
    public function forMailing(string $tripId, bool $includeNew, int $limit): array
    {
        $rows = [];
        $query = Booking::query()->where('trip_id', $tripId)->where('status', '!=', BookingStatus::Cancelled->value)
            ->whereNull('anonymized_at')->orderBy('created_at')->orderBy('id')->limit($limit);
        if (! $includeNew) {
            $query->where('status', '!=', BookingStatus::New->value);
        }
        foreach ($query->get(['id', 'person_id']) as $booking) {
            $rows[] = ['id' => $booking->id, 'person_id' => $booking->person_id];
        }

        return $rows;
    }

    /**
     * The bookings of these persons, newest first, for the traveller's own overview: what the traveller may see of a
     * booking (reference, trip, status, payment choice and amount), nothing else.
     *
     * @param  list<string>  $personIds
     * @return list<array{id: string, reference: string, trip_id: string, status: BookingStatus, payment_choice: string, price_cents: int|null, created_at: \DateTimeInterface}>
     */
    public function forPersons(array $personIds, int $limit): array
    {
        if ($personIds === []) {
            return [];
        }
        $rows = [];
        foreach (Booking::query()->whereIn('person_id', $personIds)->whereNull('anonymized_at')
            ->orderByDesc('created_at')->orderBy('id')->limit($limit)->get(['id', 'reference', 'trip_id', 'status', 'payment_choice', 'price_cents', 'created_at']) as $booking) {
            $rows[] = ['id' => $booking->id, 'reference' => $booking->reference, 'trip_id' => $booking->trip_id, 'status' => $booking->status,
                'payment_choice' => $booking->payment_choice, 'price_cents' => $booking->price_cents, 'created_at' => $booking->created_at];
        }

        return $rows;
    }

    /**
     * One booking as far as the infobrief needs it.
     *
     * @return array{id: string, person_id: string, trip_id: string, anonymized: bool, cancelled: bool}|null
     */
    public function find(string $id): ?array
    {
        return $this->findMany([$id])[$id] ?? null;
    }

    /**
     * The same for several bookings in one query, keyed by booking id; an unknown booking is left out.
     *
     * @param  list<string>  $ids
     * @return array<string, array{id: string, person_id: string, trip_id: string, anonymized: bool, cancelled: bool}>
     */
    public function findMany(array $ids): array
    {
        $result = [];
        foreach (Booking::query()->whereKey(array_values(array_unique($ids)))->get(['id', 'person_id', 'trip_id', 'status', 'anonymized_at']) as $booking) {
            $result[$booking->id] = [
                'id' => $booking->id, 'person_id' => $booking->person_id, 'trip_id' => $booking->trip_id,
                'anonymized' => $booking->anonymized_at !== null, 'cancelled' => $booking->status === BookingStatus::Cancelled,
            ];
        }

        return $result;
    }

    /**
     * The person of each booking, keyed by booking id; an unknown booking is left out.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function personIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $result = [];
        foreach (Booking::query()->whereKey(array_values(array_unique($ids)))->get(['id', 'person_id']) as $booking) {
            $result[$booking->id] = $booking->person_id;
        }

        return $result;
    }
}
