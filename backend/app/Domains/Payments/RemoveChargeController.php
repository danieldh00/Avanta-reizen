<?php

namespace App\Domains\Payments;

use App\Domains\Audit\AuditLog;
use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingCharge;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * DELETE /api/betalingen/{booking}/bedragen/{charge}: takes an amount away. The line is marked, not deleted: it stays
 * visible under the removed amounts and stops counting. A charge of another booking, or one that is already removed,
 * gives 404. `version` as with a payment.
 */
class RemoveChargeController
{
    public function __invoke(Request $request, Booking $booking, string $charge, PaymentLedger $ledger, AuditLog $audit, PaymentPresenter $presenter): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        /** @var array{version: string} $input */
        $input = $request->validate(['version' => ['required', 'string', 'max:64']]);
        abort_unless(BookingCharge::query()->where('booking_id', $booking->id)->whereNull('removed_at')->whereKey($charge)->exists(), 404);

        $outcome = DB::transaction(fn (): array => $ledger->change($booking, $input['version'], $user->id, 'Automatisch na een weggehaald bedrag.',
            function (Booking $locked) use ($charge, $user, $audit): void {
                $line = $locked->charges()->whereNull('removed_at')->whereKey($charge)->first();
                abort_if($line === null, 404);
                $line->forceFill(['removed_at' => now(), 'removed_by' => $user->id])->save();
                $audit->record('payment.charge_removed', $user->id, $locked, ['kind' => $line->kind->value]);
            }));

        return StaleLines::answer($outcome, fn (): JsonResponse => response()->json(['data' => $presenter->detail($booking->refresh())]));
    }
}
