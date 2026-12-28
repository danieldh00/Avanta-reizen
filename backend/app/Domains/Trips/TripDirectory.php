<?php

namespace App\Domains\Trips;

/**
 * Read-only overview of trips for other domains (bookings, participants): chosen fields only, never the model.
 */
final class TripDirectory
{
    /** How long after departure office can still write the participants about a trip. */
    private const MESSAGE_DAYS = 60;

    /**
     * Short descriptions of the given trips, keyed by id; an unknown id is left out. The price is the one that counts
     * today (CurrentPrice): the old price again once an offer has ended.
     *
     * @param  list<string>  $ids
     * @return array<string, array{id: string, title: string, slug: string, code: string|null, departure_date: string, duration_days: int|null, capacity: int|null, fully_booked: bool, price_cents: int|null, deposit_cents: int|null, extra_costs_cents: int|null, guide_id: string|null, published: bool}>
     */
    public function summariesFor(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $summaries = [];
        $trips = Trip::query()->whereKey(array_values(array_unique($ids)))->get(['id', 'title', 'slug', 'trip_code', 'departure_date',
            'duration_days', 'capacity', 'fully_booked', 'price_cents', 'old_price_cents', 'offer_until', 'deposit_cents', 'extra_costs_cents', 'guide_id', 'published']);
        foreach ($trips as $trip) {
            $summaries[$trip->id] = [
                'id' => $trip->id,
                'title' => $trip->title,
                'slug' => $trip->slug,
                'code' => $trip->trip_code,
                'departure_date' => $trip->departure_date->format('Y-m-d'),
                'duration_days' => $trip->duration_days,
                'capacity' => $trip->capacity,
                'fully_booked' => $trip->fully_booked,
                'price_cents' => CurrentPrice::of($trip->price_cents, $trip->old_price_cents, $trip->offer_until?->format('Y-m-d'))['price_cents'],
                'deposit_cents' => $trip->deposit_cents,
                'extra_costs_cents' => $trip->extra_costs_cents,
                'guide_id' => $trip->guide_id,
                'published' => $trip->published,
            ];
        }

        return $summaries;
    }

    /**
     * Trips that depart today or later (date in Amsterdam), earliest first, for choosing a trip when entering a
     * booking. Published or not: office may book a departure that is not on the site (yet).
     *
     * @return list<array{id: string, title: string, code: string|null, departure_date: string, capacity: int|null, fully_booked: bool, published: bool}>
     */
    public function upcoming(int $limit = 300): array
    {
        $today = now('Europe/Amsterdam')->format('Y-m-d');
        $trips = Trip::query()->where('departure_date', '>=', $today)->orderBy('departure_date')->orderBy('title')
            ->limit($limit)->get(['id', 'title', 'slug', 'trip_code', 'departure_date', 'capacity', 'fully_booked', 'published']);

        return array_values($trips->map(fn (Trip $trip): array => [
            'id' => $trip->id,
            'title' => $trip->title,
            'code' => $trip->trip_code,
            'departure_date' => $trip->departure_date->format('Y-m-d'),
            'capacity' => $trip->capacity,
            'fully_booked' => $trip->fully_booked,
            'published' => $trip->published,
        ])->all());
    }

    /** The last day of a trip in SQL: departure plus duration minus one, without a duration the departure day. */
    private const RETURN_SQL = 'departure_date + (greatest(coalesce(duration_days, 1), 1) - 1)';

    /**
     * Trips to write the participants about: the coming departures (soonest first), then the departures of the last
     * MESSAGE_DAYS days (latest first), for a message during the trip or after coming home.
     *
     * @return list<array{id: string, title: string, code: string|null, departure_date: string}>
     */
    public function forMessages(): array
    {
        $today = now('Europe/Amsterdam')->startOfDay();
        $past = Trip::query()->where('departure_date', '<', $today->format('Y-m-d'))
            ->where('departure_date', '>=', $today->subDays(self::MESSAGE_DAYS)->format('Y-m-d'))
            ->orderByDesc('departure_date')->orderBy('title')->limit(300)->get(['id', 'title', 'trip_code', 'departure_date']);

        return [
            ...array_map(fn (array $trip): array => ['id' => $trip['id'], 'title' => $trip['title'], 'code' => $trip['code'],
                'departure_date' => $trip['departure_date']], $this->upcoming()),
            ...array_values($past->map(fn (Trip $trip): array => ['id' => $trip->id, 'title' => $trip->title, 'code' => $trip->trip_code,
                'departure_date' => $trip->departure_date->format('Y-m-d')])->all()),
        ];
    }

    /**
     * Ids of the trips that return on or after the given date (Y-m-d), earliest departure first, at most `$limit`: the
     * trips a list of departures needs, so old trips cannot crowd out the coming ones. A long trip counts until it is
     * back.
     *
     * @param  list<string>|null  $onlyIds  only these trips (the filter is in the query, before the limit); null = all
     * @return list<string>
     */
    public function idsReturningFrom(string $date, ?array $onlyIds = null, int $limit = 300): array
    {
        if ($onlyIds === []) {
            return [];
        }
        $ids = [];
        $query = Trip::query()->whereRaw(self::RETURN_SQL.' >= ?::date', [$date]);
        if ($onlyIds !== null) {
            $query->whereKey($onlyIds);
        }
        foreach ($query->orderBy('departure_date')->orderBy('id')->limit($limit)->get(['id']) as $trip) {
            $ids[] = $trip->id;
        }

        return $ids;
    }

    /**
     * Ids of the trips that returned before the given date (Y-m-d), latest first.
     *
     * @return list<string>
     */
    public function idsReturnedBefore(string $date, int $limit = 300): array
    {
        $ids = [];
        foreach (Trip::query()->whereRaw(self::RETURN_SQL.' < ?::date', [$date])
            ->orderByDesc('departure_date')->orderBy('id')->limit($limit)->get(['id']) as $trip) {
            $ids[] = $trip->id;
        }

        return $ids;
    }

    /** The number of trips that are not published (for the overview). */
    public function draftCount(): int
    {
        return Trip::query()->where('published', false)->count();
    }

    /**
     * The ids of the trips led by this guide, for the scope of a guide's own trips.
     *
     * @return list<string>
     */
    public function idsGuidedBy(string $guideId): array
    {
        $ids = [];
        foreach (Trip::query()->where('guide_id', $guideId)->orderBy('departure_date')->pluck('id') as $id) {
            if (is_string($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
