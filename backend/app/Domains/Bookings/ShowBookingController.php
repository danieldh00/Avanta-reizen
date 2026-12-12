<?php

namespace App\Domains\Bookings;

use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/aanmeldingen/{booking}: one booking with its history and expected amounts; outside the user's scope 404.
 */
class ShowBookingController
{
    public function __invoke(Request $request, string $booking, BookingScope $scope, BookingPresenter $presenter): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);
        $found = $scope->apply(Booking::query(), $viewer)->whereKey($booking)->firstOrFail();

        return response()->json(['data' => $presenter->detail($found, $viewer)]);
    }
}
