<?php

namespace App\Domains\Persons;

use Illuminate\Database\Query\Builder;

/**
 * What the persons domain needs to know about bookings, without knowing their tables. Bookings binds the real one.
 */
interface PersonBookings
{
    /**
     * One row per person with a booking: `person_id` and `end_date`, the last day of the latest trip (of a cancelled
     * booking the day it was cancelled). Used as a subquery by the retention rules.
     */
    public function lastDays(): Builder;

    /**
     * The trips both persons have an active booking for: merging them would leave two bookings of one person on that
     * trip.
     *
     * @return list<array{title: string, departure_date: string, bookings: list<array{id: string, reference: string}>}>
     */
    public function onSameTrip(string $personId, string $otherId): array;
}
