<?php

namespace App\Domains\Trips;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/reizen/{trip}: one trip with prices, categories, guide, photos and gallery.
 */
class ShowTripController
{
    public function __invoke(Trip $trip, TripPresenter $presenter): JsonResponse
    {
        return response()->json($presenter->detail($trip));
    }
}
