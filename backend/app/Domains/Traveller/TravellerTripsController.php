<?php

namespace App\Domains\Traveller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/reiziger/reizen: the bookings of the logged-in traveller (see TravellerTrips for what is shown).
 */
class TravellerTripsController
{
    public function __invoke(Request $request, TravellerTrips $trips): JsonResponse
    {
        $account = TravellerGuard::sessionOf($request)?->account;
        abort_if($account === null, 401);

        return response()->json(['items' => $trips->of($account)]);
    }
}
