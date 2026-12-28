<?php

namespace App\Domains\Payments;

use App\Domains\Audit\AuditLog;
use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingCharge;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Settings\SettingsService;
use App\Domains\Trips\TripDirectory;
use Illuminate\Support\Collection;

/**
 * The lines of one booking (charges and payments), its calculated position and the automatic status step after a
 * change. Every change goes through change(): the booking row is locked, the version the screen showed is compared
 * (a double click or a second tab gets 409 instead of a second payment), and the status moves along with the payments
 * in the same transaction, with a line in the history and the audit log.
 */
final class PaymentLedger
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly TripDirectory $trips,
        private readonly AuditLog $audit,
    ) {}

    /**
     * @return array{charges: Collection<int, BookingCharge>, removed: Collection<int, BookingCharge>, payments: Collection<int, Payment>}
     */
    public function lines(Booking $booking): array
    {
        $charges = $booking->charges()->orderBy('created_at')->orderBy('id')->get();

        return [
            'charges' => $charges->whereNull('removed_at')->values(),
            'removed' => $charges->whereNotNull('removed_at')->values(),
            'payments' => Payment::query()->where('booking_id', $booking->id)->orderBy('received_on')->orderBy('created_at')->orderBy('id')->get(),
        ];
    }

    /**
     * @param  array{charges: Collection<int, BookingCharge>, payments: Collection<int, Payment>}  $lines
     */
    public function summary(Booking $booking, array $lines): PaymentSummary
    {
        $trip = $this->trips->summariesFor([$booking->trip_id])[$booking->trip_id] ?? null;
        $fees = $lines['charges']->filter(fn (BookingCharge $charge): bool => $charge->kind->isFee());

        return PaymentSummary::calculate(
            $booking->status,
            $booking->payment_choice,
            $booking->deposit_cents,
            $booking->created_at,
            $trip['departure_date'] ?? null,
            $lines['charges']->reduce(fn (int $sum, BookingCharge $charge): int => $sum + $charge->amount_cents, 0),
            $fees->reduce(fn (int $sum, BookingCharge $charge): int => $sum + $charge->amount_cents, 0),
            $lines['charges']->contains(fn (BookingCharge $charge): bool => $charge->kind->saysPrice()),
            $lines['payments']->reduce(fn (int $sum, Payment $payment): int => $sum + $payment->amount_cents, 0),
            PaymentSettings::terms($this->settings),
            self::today(),
        );
    }

    /**
     * A fingerprint of the lines: changes with every new payment and every added or removed charge.
     *
     * @param  array{charges: Collection<int, BookingCharge>, payments: Collection<int, Payment>}  $lines
     */
    public static function version(array $lines): string
    {
        $ids = [
            ...$lines['charges']->map(fn (BookingCharge $charge): string => $charge->id)->all(),
            '|',
            ...$lines['payments']->map(fn (Payment $payment): string => $payment->id)->all(),
        ];

        return substr(hash('sha256', implode(',', $ids)), 0, 16);
    }

    /**
     * Runs a change on a locked booking; call inside a transaction. Answers 'stale' when the lines changed since the
     * screen loaded them (the controller gives 409), else 'done' with the status the booking moved to (null = stayed).
     *
     * @param  callable(Booking): void  $change
     * @return array{status: 'stale'}|array{status: 'done', moved_to: BookingStatus|null}
     */
    public function change(Booking $booking, string $version, string $actorId, string $note, callable $change): array
    {
        $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
        abort_if($locked->anonymized_at !== null, 409, 'Deze aanmelding is geanonimiseerd.');
        if (! hash_equals(self::version($this->lines($locked)), $version)) {
            return ['status' => 'stale'];
        }
        $change($locked);

        $to = $this->advance($locked, $actorId, $note);

        return ['status' => 'done', 'moved_to' => $to];
    }

    /**
     * Moves a locked booking along with its payments (call inside a transaction, after the lines changed). The actor
     * is null for a step the system takes itself, such as an online payment. Returns the new status, null = stayed.
     */
    public function advance(Booking $locked, ?string $actorId, string $note): ?BookingStatus
    {
        $summary = $this->summary($locked, $this->lines($locked));
        $to = $summary->nextBookingStatus($locked->status);
        if ($to !== null) {
            $from = $locked->status;
            $locked->status = $to;
            $locked->status_changed_at = now()->toImmutable();
            $locked->save();
            $locked->events()->create(['from_status' => $from, 'to_status' => $to, 'actor_id' => $actorId, 'note' => $note]);
            $this->audit->record('booking.status_changed', $actorId, $locked, ['from' => $from->value, 'to' => $to->value]);
        }

        return $to;
    }

    public static function today(): string
    {
        return now('Europe/Amsterdam')->format('Y-m-d');
    }
}
