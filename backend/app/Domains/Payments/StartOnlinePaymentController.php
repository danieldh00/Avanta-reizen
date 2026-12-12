<?php

namespace App\Domains\Payments;

use App\Support\PublicForms\VisitorAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /api/public/betalen/{link}/start: starts a payment for the open term and answers the Mollie checkout address.
 * Besides the route limit per visitor, at most ten starts per ten minutes per booking, so one link cannot be used to
 * flood Mollie.
 */
class StartOnlinePaymentController
{
    private const PER_BOOKING = 10;

    public function __invoke(Request $request, string $link, PayPage $page, OnlinePayments $online): JsonResponse
    {
        $booking = $page->bookingFor($link);
        if ($booking === null) {
            return response()->json(['message' => 'Deze betaallink klopt niet. Gebruik de link uit de laatste mail van Avanta reizen.'], 404);
        }
        $key = 'pay-start:'.$booking->id;
        if (RateLimiter::tooManyAttempts($key, self::PER_BOOKING)) {
            return response()->json(['message' => 'Je hebt het betaalscherm al vaak geopend. Probeer het over tien minuten opnieuw.'], 429);
        }
        RateLimiter::hit($key, 600);
        $outcome = $online->start($booking->id);
        if ($outcome['status'] === 'ok') {
            return response()->json(['data' => ['checkout_url' => $outcome['checkout_url']]]);
        }
        $status = $outcome['status'];

        return response()->json(['message' => PayPage::MESSAGES[$status] ?? 'Deze betaallink klopt niet.'],
            match ($status) {
                'weg' => 404,
                'mislukt' => 502,
                'uit' => 503,
                default => 409,
            });
    }
}
