<?php

namespace App\Domains\Bookings;

use App\Domains\Persons\OngoingBookings;
use App\Domains\Trips\TripDirectory;
use Carbon\CarbonImmutable;

/**
 * The real OngoingBookings: a booking that is not cancelled, for a trip that ends today or later (departure plus the
 * duration in days; without a duration the departure day itself).
 */
final class BookingsUntilTripEnd implements OngoingBookings
{
    public function __construct(private readonly TripDirectory $trips) {}

    public function exist(string $personId): bool
    {
        $tripIds = array_values(array_unique(Booking::query()->where('person_id', $personId)
            ->where('status', '!=', BookingStatus::Cancelled->value)->get(['trip_id'])
            ->map(fn (Booking $booking): string => $booking->trip_id)->all()));
        $today = CarbonImmutable::now('Europe/Amsterdam')->startOfDay();
        foreach ($this->trips->summariesFor($tripIds) as $trip) {
            $end = CarbonImmutable::createFromFormat('Y-m-d', $trip['departure_date'], 'Europe/Amsterdam')?->startOfDay()
                ->addDays(max(0, ($trip['duration_days'] ?? 1) - 1));
            if ($end !== null && $end->greaterThanOrEqualTo($today)) {
                return true;
            }
        }

        return false;
    }
}
