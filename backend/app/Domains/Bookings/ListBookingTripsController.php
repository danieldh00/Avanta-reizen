<?php

namespace App\Domains\Bookings;

use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/aanmeldingen/vertrekken: the departures to filter the bookings on, within the scope of the user (a trip
 * leader only sees the own departures).
 */
class ListBookingTripsController
{
    public function __invoke(Request $request, BookingScope $scope, BookingTripOptions $options): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);

        return response()->json(['items' => $options->list($scope->apply(Booking::query(), $viewer))]);
    }
}
