<?php

namespace App\Domains\Payments;

use App\Domains\Bookings\BookingStatus;
use Closure;
use Illuminate\Http\JsonResponse;

/**
 * The common answer after PaymentLedger::change(): 409 when the lines changed meanwhile, otherwise the given answer.
 */
final class StaleLines
{
    /**
     * @param  array{status: 'stale'}|array{status: 'done', moved_to: BookingStatus|null}  $outcome
     * @param  Closure(): JsonResponse  $done
     */
    public static function answer(array $outcome, Closure $done): JsonResponse
    {
        if ($outcome['status'] === 'stale') {
            return response()->json(['message' => 'De betalingen van deze aanmelding zijn intussen gewijzigd (of het formulier is twee keer verstuurd). Controleer de stand en probeer het zo nodig opnieuw.'], 409);
        }

        return $done();
    }
}
