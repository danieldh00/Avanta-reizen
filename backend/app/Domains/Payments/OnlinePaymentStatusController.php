<?php

namespace App\Domains\Payments;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/public/betalen/{link}/status: where the traveller lands after paying. Does not wait for the webhook: while
 * the last payment is not final the state is asked at Mollie right now.
 */
class OnlinePaymentStatusController
{
    public function __invoke(string $link, PayPage $page, OnlinePayments $online): JsonResponse
    {
        $booking = $page->bookingFor($link);
        if ($booking === null) {
            return response()->json(['message' => 'Deze betaallink klopt niet.'], 404)->header('Cache-Control', 'no-store');
        }
        $last = $online->latestFor($booking->id);
        $state = $last?->status;
        if ($last !== null && $last->provider_ref !== null && ! $last->status->final() && $online->enabled()) {
            $outcome = $online->refresh($last->provider_ref);
            if ($outcome['status'] === 'ok') {
                $state = $outcome['state'];
            }
        }

        return response()->json(['data' => [
            'state' => $state?->value,
            'label' => $state?->label(),
            'retry' => in_array($state, [OnlinePaymentStatus::Canceled, OnlinePaymentStatus::Expired, OnlinePaymentStatus::Failed], true),
        ]])->header('Cache-Control', 'no-store');
    }
}
