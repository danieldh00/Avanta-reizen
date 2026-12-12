<?php

namespace App\Domains\Payments;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/public/betalen/{link}: the open term of a booking behind its payment link. A wrong link is a plain 404.
 */
class ShowPayPageController
{
    public function __invoke(string $link, PayPage $page): JsonResponse
    {
        $booking = $page->bookingFor($link);
        if ($booking === null) {
            return response()->json(['message' => 'Deze betaallink klopt niet. Gebruik de link uit de laatste mail van Avanta reizen.'], 404)->header('Cache-Control', 'no-store');
        }

        return response()->json(['data' => $page->describe($booking)])->header('Cache-Control', 'no-store');
    }
}
