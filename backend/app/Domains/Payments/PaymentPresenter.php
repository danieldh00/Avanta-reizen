<?php

namespace App\Domains\Payments;

use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingCharge;
use App\Domains\Bookings\BookingPresenter;
use App\Domains\Identity\UserDirectory;
use Illuminate\Support\Collection;

/**
 * The payment page of one booking for the SPA: the booking (reference, status, participant, trip), the calculated
 * position, a warning when the status no longer fits, the version for the next change, and the lines with who added
 * them. Names come from the directories in one query each.
 */
final class PaymentPresenter
{
    public function __construct(
        private readonly BookingPresenter $bookings,
        private readonly PaymentLedger $ledger,
        private readonly UserDirectory $users,
        private readonly OnlinePayments $online,
        private readonly PaymentReminders $reminders,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function detail(Booking $booking): array
    {
        $lines = $this->ledger->lines($booking);
        $summary = $this->ledger->summary($booking, $lines);
        $all = $lines['charges']->concat($lines['removed']);
        $reminderLines = PaymentReminder::query()->where('booking_id', $booking->id)->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get();
        $names = $this->users->namesFor([
            ...$all->map(fn (BookingCharge $charge): ?string => $charge->created_by)->all(),
            ...$lines['removed']->map(fn (BookingCharge $charge): ?string => $charge->removed_by)->all(),
            ...$lines['payments']->map(fn (Payment $payment): ?string => $payment->created_by)->all(),
            ...$reminderLines->map(fn (PaymentReminder $reminder): ?string => $reminder->created_by)->all(),
        ]);
        $name = fn (?string $id): ?string => $id === null ? null : ($names[$id] ?? 'Verwijderde gebruiker');

        return [
            'booking' => $this->bookings->summaries([$booking])[0] + [
                'payment_choice' => $booking->payment_choice,
                'anonymized' => $booking->anonymized_at !== null,
            ],
            'summary' => $summary->toArray(),
            'status_warning' => $summary->statusMismatch($booking->status),
            'version' => PaymentLedger::version($lines),
            'charges' => $this->charges($lines['charges'], $name),
            'removed_charges' => $lines['removed']->map(fn (BookingCharge $charge): array => $this->charge($charge, $name) + [
                'removed_at' => $charge->removed_at?->toIso8601String(),
                'removed_by_name' => $name($charge->removed_by),
            ])->all(),
            'online' => [
                'enabled' => $this->online->enabled(),
                'pay_link' => $this->online->linkFor($booking->id),
                'payments' => $this->online->listFor($booking)->map(fn (OnlinePayment $line): array => [
                    'id' => $line->id,
                    'kind' => $line->kind,
                    'amount_cents' => $line->amount_cents,
                    'status' => $line->status->value,
                    'status_label' => $line->status->label(),
                    'created_at' => $line->created_at->toIso8601String(),
                    'paid_at' => $line->paid_at?->toIso8601String(),
                ])->values()->all(),
            ],
            'reminders' => [
                'can_send' => $this->reminders->canSend(),
                'items' => $reminderLines
                    ->map(fn (PaymentReminder $reminder): array => [
                        'id' => $reminder->id,
                        'kind' => $reminder->kind,
                        'trigger' => $reminder->trigger,
                        'created_at' => $reminder->created_at->toIso8601String(),
                        'created_by_name' => $name($reminder->created_by),
                    ])->values()->all(),
            ],
            'payments' => $lines['payments']->map(fn (Payment $payment): array => [
                'id' => $payment->id,
                'amount_cents' => $payment->amount_cents,
                'method' => $payment->method->value,
                'method_label' => $payment->method->label(),
                'received_on' => $payment->received_on->format('Y-m-d'),
                'note' => $payment->note,
                'online' => $payment->provider_ref !== null,
                'created_at' => $payment->created_at->toIso8601String(),
                'created_by_name' => $name($payment->created_by),
            ])->all(),
        ];
    }

    /**
     * @param  Collection<int, BookingCharge>  $charges
     * @param  callable(?string): ?string  $name
     * @return list<array<string, mixed>>
     */
    private function charges(Collection $charges, callable $name): array
    {
        return array_values($charges->map(fn (BookingCharge $charge): array => $this->charge($charge, $name))->all());
    }

    /**
     * @param  callable(?string): ?string  $name
     * @return array<string, mixed>
     */
    private function charge(BookingCharge $charge, callable $name): array
    {
        return [
            'id' => $charge->id,
            'kind' => $charge->kind->value,
            'kind_label' => $charge->kind->label(),
            'description' => $charge->description,
            'amount_cents' => $charge->amount_cents,
            'created_at' => $charge->created_at->toIso8601String(),
            'created_by_name' => $name($charge->created_by),
        ];
    }
}
