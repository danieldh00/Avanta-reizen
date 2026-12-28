<?php

namespace App\Domains\Bookings;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The day a retention term of a booking starts to count, as SQL: of a cancelled booking the day it was cancelled,
 * otherwise the last day of the trip (departure plus duration minus one; without a duration the departure day).
 * Days are dates in the Netherlands.
 */
final class BookingEnd
{
    public const CANCELLED_SQL = "(coalesce(b.cancelled_at, b.status_changed_at, b.created_at) AT TIME ZONE 'Europe/Amsterdam')::date";

    public const SQL = "CASE WHEN b.status = 'geannuleerd' THEN ".self::CANCELLED_SQL
        .' ELSE t.departure_date + (greatest(coalesce(t.duration_days, 1), 1) - 1) END';

    /** Bookings as `b` with their trip as `t`, for a query with SQL. */
    public static function query(): Builder
    {
        return DB::table('bookings', 'b')->join('trips as t', 't.id', '=', 'b.trip_id');
    }
}
