<?php

namespace App\Domains\Payments;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/public/betalen/webhook: Mollie reports that a payment changed, with only its id in the field `id`. The
 * body is never trusted: refresh() asks Mollie for the payment. An unknown id gets 200 (nothing to report, nothing to
 * retry); a failed lookup gets 503, so Mollie tries again later.
 */
class MollieWebhookController
{
    public function __invoke(Request $request, OnlinePayments $online): JsonResponse
    {
        $id = $request->input('id');
        $outcome = $online->refresh(is_string($id) ? $id : '');
        if ($outcome['status'] === 'mislukt') {
            return response()->json(['message' => 'Later opnieuw.'], 503);
        }

        return response()->json(['message' => 'ok']);
    }
}
