<?php

namespace App\Domains\Payments;

use App\Domains\Bookings\Booking;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/betalingen/{booking}: the payment page of one booking (right betalingen for all trips).
 */
class ShowPaymentsController
{
    public function __invoke(Booking $booking, PaymentPresenter $presenter): JsonResponse
    {
        return response()->json(['data' => $presenter->detail($booking)]);
    }
}
