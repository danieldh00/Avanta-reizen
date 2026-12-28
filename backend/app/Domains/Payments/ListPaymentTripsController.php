<?php

namespace App\Domains\Payments;

use App\Domains\Bookings\BookingTripOptions;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/betalingen/vertrekken: the departures to filter the payment overview on (right betalingen).
 */
class ListPaymentTripsController
{
    public function __invoke(BookingTripOptions $options): JsonResponse
    {
        return response()->json(['items' => $options->list()]);
    }
}
