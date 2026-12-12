<?php

namespace App\Domains\Payments;

use App\Domains\Audit\AuditLog;
use App\Domains\Bookings\Booking;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * POST /api/betalingen/{booking}/betalingen: registers a received payment (a negative amount for a refund). The
 * amount comes in cents; the date of receipt may not lie in the future. `version` is the version the screen showed:
 * another change in between gives 409. A confirmed booking moves along to aanbetaald or betaald.
 */
class StorePaymentController
{
    public function __invoke(Request $request, Booking $booking, PaymentLedger $ledger, AuditLog $audit, PaymentPresenter $presenter): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        /** @var array{amount_cents: int, method: string, received_on: string, note?: string|null, version: string} $input */
        $input = $request->validate([
            'amount_cents' => ['required', 'integer', 'not_in:0', 'between:-100000000,100000000'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'received_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.PaymentLedger::today()],
            'note' => ['nullable', 'string', 'max:'.Payment::NOTE_MAX],
            'version' => ['required', 'string', 'max:64'],
        ], [
            'amount_cents.*' => 'Vul een bedrag in, bijvoorbeeld 250,00.',
            'method.*' => 'Kies hoe er is betaald.',
            'received_on.*' => 'Vul de datum van ontvangst in (niet in de toekomst).',
        ]);
        $amount = (int) $input['amount_cents'];

        $outcome = DB::transaction(fn (): array => $ledger->change($booking, $input['version'], $user->id,
            'Automatisch na een betaling van '.Money::format($amount).'.',
            function (Booking $locked) use ($input, $amount, $user, $audit): void {
                Payment::query()->create([
                    'booking_id' => $locked->id,
                    'amount_cents' => $amount,
                    'method' => $input['method'],
                    'received_on' => $input['received_on'],
                    'note' => trim((string) ($input['note'] ?? '')),
                    'created_by' => $user->id,
                ]);
                $audit->record('payment.registered', $user->id, $locked, ['amount_cents' => $amount, 'method' => $input['method']]);
            }));

        return StaleLines::answer($outcome, fn (): JsonResponse => response()->json(['data' => $presenter->detail($booking->refresh())], 201));
    }
}
