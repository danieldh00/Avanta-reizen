<?php

namespace App\Domains\Payments;

use App\Domains\Bookings\BookingCharge;
use App\Domains\Bookings\BookingStatus;
use Carbon\CarbonImmutable;

/**
 * @phpstan-type SummaryArray array{total_cents: int, paid_cents: int, balance_cents: int, deposit_required_cents: int, deposit_open_cents: int, deposit_due_on: string, balance_due_on: string|null, priced: bool, state: string, state_label: string, overdue: string}
 *
 * The calculated payment position of one booking:
 * - total = the active charges, paid = all payments;
 * - deposit required = the whole total for "totaal", otherwise the trip's deposit plus booking fee and SGR, at most the
 *   total, and nothing when the trip has no deposit (office tells the amount; only the balance can be late then);
 * - without a price (`priced`: the active lines are only booking fee, SGR and discount) nothing is asked yet: no term, nothing
 *   late and no step of the booking status, until office adds the amount. A full discount is a known price;
 * - deposit due = booking day + deposit days; balance due = departure − days before, never before the deposit due day
 *   (and the deposit day for "totaal");
 * - overdue (aanbetaling or restant) only for a booking that is not cancelled.
 * Nothing of this is stored: settings and lines may change and the position follows.
 */
final readonly class PaymentSummary
{
    public function __construct(
        public int $totalCents,
        public int $paidCents,
        public int $depositRequiredCents,
        public string $depositDueOn,
        public ?string $balanceDueOn,
        public PaymentState $state,
        public string $overdue,
        public bool $priced,
    ) {}

    /**
     * @param  int  $feeCents  the active booking fee and SGR lines together (part of the deposit)
     * @param  bool  $priced  whether an active line says what the trip costs (ChargeKind::saysPrice)
     * @param  string|null  $departureDate  Y-m-d, null when the trip has no date
     * @param  string  $today  Y-m-d in Europe/Amsterdam
     */
    public static function calculate(
        BookingStatus $status,
        string $paymentChoice,
        ?int $depositCents,
        CarbonImmutable $bookedAt,
        ?string $departureDate,
        int $totalCents,
        int $feeCents,
        bool $priced,
        int $paidCents,
        PaymentTerms $terms,
        string $today,
    ): self {
        $payInFull = $paymentChoice === 'totaal';
        $depositRequired = $payInFull
            ? ($priced ? max($totalCents, 0) : 0)
            : BookingCharge::depositRequired($depositCents, $feeCents, $totalCents, $priced);

        $depositDue = $bookedAt->setTimezone('Europe/Amsterdam')->startOfDay()->addDays($terms->depositDays)->format('Y-m-d');
        $balanceDue = match (true) {
            $payInFull => $depositDue,
            $departureDate === null => null,
            default => max($depositDue, CarbonImmutable::parse($departureDate)->subDays($terms->balanceDaysBefore)->format('Y-m-d')),
        };

        $state = match (true) {
            $totalCents <= 0 && $paidCents === 0 => PaymentState::Nothing,
            $paidCents > $totalCents => PaymentState::Overpaid,
            $paidCents >= $totalCents => PaymentState::Paid,
            $paidCents > 0 && $paidCents >= $depositRequired => PaymentState::DepositPaid,
            default => PaymentState::Open,
        };

        $overdue = '';
        if ($priced && $status !== BookingStatus::Cancelled) {
            if ($paidCents < $depositRequired && $today > $depositDue) {
                $overdue = 'aanbetaling';
            } elseif ($paidCents < $totalCents && $balanceDue !== null && $today > $balanceDue) {
                $overdue = 'restant';
            }
        }

        return new self($totalCents, $paidCents, $depositRequired, $depositDue, $balanceDue, $state, $overdue, $priced);
    }

    public function balanceCents(): int
    {
        return $this->totalCents - $this->paidCents;
    }

    public function depositOpenCents(): int
    {
        return max($this->depositRequiredCents - $this->paidCents, 0);
    }

    /**
     * The status the booking moves to after a change in the lines: only forward from confirmed or deposit paid, never
     * from new (office confirms first) or cancelled. Null = stays.
     */
    public function nextBookingStatus(BookingStatus $status): ?BookingStatus
    {
        if (! $this->priced) {
            return null;
        }
        if (($status === BookingStatus::Confirmed || $status === BookingStatus::DepositPaid) && $this->state->paidInFull()) {
            return BookingStatus::Paid;
        }
        if ($status === BookingStatus::Confirmed && $this->state === PaymentState::DepositPaid) {
            return BookingStatus::DepositPaid;
        }

        return null;
    }

    /**
     * A warning when the booking status no longer fits the payments (for instance after a refund); empty when it fits.
     */
    public function statusMismatch(BookingStatus $status): string
    {
        if ($status === BookingStatus::Paid && $this->state !== PaymentState::Nothing && ! $this->state->paidInFull()) {
            return 'De aanmelding staat op betaald, maar er staat nog een bedrag open.';
        }
        if ($status === BookingStatus::DepositPaid && $this->state === PaymentState::Open) {
            return 'De aanmelding staat op aanbetaald, maar de aanbetaling is niet (meer) voldaan.';
        }

        return '';
    }

    /**
     * @return SummaryArray
     */
    public function toArray(): array
    {
        return [
            'total_cents' => $this->totalCents,
            'paid_cents' => $this->paidCents,
            'balance_cents' => $this->balanceCents(),
            'deposit_required_cents' => $this->depositRequiredCents,
            'deposit_open_cents' => $this->depositOpenCents(),
            'deposit_due_on' => $this->depositDueOn,
            'balance_due_on' => $this->balanceDueOn,
            'priced' => $this->priced,
            'state' => $this->state->value,
            'state_label' => $this->state->label(),
            'overdue' => $this->overdue,
        ];
    }
}
