<?php

namespace App\Domains\Bookings;

use App\Domains\Trips\TripDirectory;
use Illuminate\Database\Eloquent\Builder;

/**
 * The departures that have bookings, for the trip filter of Aanmeldingen and Betalingen: the coming ones first
 * (soonest first), then the past ones (latest first).
 */
final class BookingTripOptions
{
    public function __construct(private readonly TripDirectory $trips) {}

    /**
     * @param  Builder<Booking>|null  $within  only the trips of these bookings (the scope of the user); null = all
     * @return list<array{id: string, title: string, code: string|null, departure_date: string}>
     */
    public function list(?Builder $within = null): array
    {
        $ids = [];
        foreach (($within ?? Booking::query())->toBase()->distinct()->pluck('trip_id') as $id) {
            if (is_string($id)) {
                $ids[] = $id;
            }
        }
        $today = now('Europe/Amsterdam')->format('Y-m-d');
        $coming = [];
        $past = [];
        foreach ($this->trips->summariesFor($ids) as $trip) {
            $option = ['id' => $trip['id'], 'title' => $trip['title'], 'code' => $trip['code'], 'departure_date' => $trip['departure_date']];
            if ($trip['departure_date'] >= $today) {
                $coming[] = $option;
            } else {
                $past[] = $option;
            }
        }
        usort($coming, fn (array $left, array $right): int => [$left['departure_date'], $left['title']] <=> [$right['departure_date'], $right['title']]);
        usort($past, fn (array $left, array $right): int => [$right['departure_date'], $left['title']] <=> [$left['departure_date'], $right['title']]);

        return [...$coming, ...$past];
    }
}
