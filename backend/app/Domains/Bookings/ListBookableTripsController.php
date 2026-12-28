<?php

namespace App\Domains\Bookings;

use App\Domains\Trips\TripDirectory;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/aanmeldingen/reizen: the departures office can enter a booking for (today or later, earliest first), with
 * the places left. `places_left` is null without a capacity; `full` follows the same rule as BookingWriter (marked
 * fully booked, or no places left), so the form can warn before the server refuses with 409.
 */
class ListBookableTripsController
{
    public function __invoke(TripDirectory $trips, BookingDirectory $bookings): JsonResponse
    {
        $upcoming = $trips->upcoming();
        $booked = $bookings->activeCounts(array_column($upcoming, 'id'), max(1, count($upcoming)));

        return response()->json(['items' => array_map(function (array $trip) use ($booked): array {
            $count = $booked[$trip['id']] ?? 0;
            $left = $trip['capacity'] === null ? null : max(0, $trip['capacity'] - $count);

            return [
                'id' => $trip['id'],
                'title' => $trip['title'],
                'code' => $trip['code'],
                'departure_date' => $trip['departure_date'],
                'booked' => $count,
                'places_left' => $left,
                'full' => $trip['fully_booked'] || $left === 0,
            ];
        }, $upcoming)]);
    }
}
