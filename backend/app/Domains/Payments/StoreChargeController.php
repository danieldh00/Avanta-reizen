<?php

namespace App\Domains\Payments;

use App\Domains\Audit\AuditLog;
use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingCharge;
use App\Domains\Bookings\ChargeKind;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/betalingen/{booking}/bedragen: adds an amount by hand: a discount (entered positive, stored negative),
 * cancellation costs or another amount (a description is required, a negative amount is allowed). The automatic lines
 * (trip price, booking fee, SGR) are made at booking and cannot be added here. `version` as with a payment.
 */
class StoreChargeController
{
    /** The kinds office may add by hand. */
    public const MANUAL_KINDS = [ChargeKind::Discount, ChargeKind::Cancellation, ChargeKind::Other];

    public function __invoke(Request $request, Booking $booking, PaymentLedger $ledger, AuditLog $audit, PaymentPresenter $presenter): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        /** @var array{kind: string, amount_cents: int, description?: string|null, version: string} $input */
        $input = $request->validate([
            'kind' => ['required', Rule::in(array_map(fn (ChargeKind $kind): string => $kind->value, self::MANUAL_KINDS))],
            'amount_cents' => ['required', 'integer', 'not_in:0', 'between:-100000000,100000000'],
            'description' => ['nullable', 'string', 'max:'.BookingCharge::DESCRIPTION_MAX],
            'version' => ['required', 'string', 'max:64'],
        ], [
            'kind.*' => 'Kies het soort bedrag.',
            'amount_cents.*' => 'Vul een bedrag in, bijvoorbeeld 50,00.',
        ]);
        $kind = ChargeKind::from($input['kind']);
        $cents = (int) $input['amount_cents'];
        $description = trim((string) ($input['description'] ?? ''));
        if ($kind !== ChargeKind::Other && $cents < 0) {
            throw ValidationException::withMessages(['amount_cents' => 'Vul het bedrag zonder minteken in; een korting gaat er vanzelf af.']);
        }
        if ($kind === ChargeKind::Other && $description === '') {
            throw ValidationException::withMessages(['description' => 'Vul een omschrijving in.']);
        }
        $stored = $kind === ChargeKind::Discount ? -$cents : $cents;

        $outcome = DB::transaction(fn (): array => $ledger->change($booking, $input['version'], $user->id, 'Automatisch na een gewijzigd bedrag.',
            function (Booking $locked) use ($kind, $stored, $description, $user, $audit): void {
                $locked->charges()->create(['kind' => $kind, 'amount_cents' => $stored, 'description' => $description, 'created_by' => $user->id]);
                $audit->record('payment.charge_added', $user->id, $locked, ['kind' => $kind->value]);
            }));

        return StaleLines::answer($outcome, fn (): JsonResponse => response()->json(['data' => $presenter->detail($booking->refresh())], 201));
    }
}
