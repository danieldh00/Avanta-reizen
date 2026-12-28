<?php

namespace Tests\Unit;

use App\Domains\Bookings\BookingStatus;
use App\Domains\Payments\PaymentState;
use App\Domains\Payments\PaymentSummary;
use App\Domains\Payments\PaymentTerms;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/**
 * The payment calculation without a database: the same rules as the current app (deposit, due dates, state, overdue,
 * the automatic status step).
 */
class PaymentSummaryTest extends TestCase
{
    private const TERMS_DEPOSIT = 7;

    private const TERMS_BALANCE = 42;

    private function summary(
        BookingStatus $status = BookingStatus::Confirmed,
        string $choice = 'aanbetaling',
        string $booked = '2027-01-10 12:00:00',
        ?string $departure = '2027-07-01',
        int $total = 131500,
        int $paid = 0,
        string $today = '2027-01-11',
        ?int $deposit = 25000,
        bool $priced = true,
    ): PaymentSummary {
        return PaymentSummary::calculate($status, $choice, $deposit, CarbonImmutable::parse($booked, 'Europe/Amsterdam'), $departure, $total, 2000, $priced, $paid,
            new PaymentTerms(self::TERMS_DEPOSIT, self::TERMS_BALANCE), $today);
    }

    public function test_the_deposit_includes_the_fees_and_the_due_dates_follow_the_terms(): void
    {
        $summary = $this->summary();
        $this->assertSame(27000, $summary->depositRequiredCents);
        $this->assertSame('2027-01-17', $summary->depositDueOn);
        $this->assertSame('2027-05-20', $summary->balanceDueOn);
        $this->assertSame(PaymentState::Open, $summary->state);
        $this->assertSame(131500, $summary->balanceCents());
        $this->assertSame(27000, $summary->depositOpenCents());
        $this->assertSame('', $summary->overdue);
    }

    public function test_a_full_discount_is_a_known_price_and_an_unknown_price_asks_nothing(): void
    {
        // Trip price minus the same discount: only the fees are left, and those are asked, late and settled as usual.
        $free = $this->summary(total: 2000, today: '2027-01-18');
        $this->assertSame(2000, $free->depositRequiredCents);
        $this->assertSame('aanbetaling', $free->overdue);
        $this->assertSame(BookingStatus::Paid, $this->summary(total: 2000, paid: 2000)->nextBookingStatus(BookingStatus::Confirmed));
        $this->assertSame(2000, $this->summary(choice: 'totaal', total: 2000)->depositRequiredCents);

        $unknown = $this->summary(total: 2000, today: '2027-06-18', priced: false);
        $this->assertSame(0, $unknown->depositRequiredCents);
        $this->assertSame('', $unknown->overdue);
        $this->assertNull($this->summary(total: 2000, paid: 2000, priced: false)->nextBookingStatus(BookingStatus::Confirmed));
    }

    public function test_without_a_deposit_on_the_trip_only_the_balance_can_be_late(): void
    {
        foreach ([null, 0] as $deposit) {
            $summary = $this->summary(today: '2027-02-01', deposit: $deposit);
            $this->assertSame(0, $summary->depositRequiredCents);
            $this->assertSame('', $summary->overdue);
        }
        $this->assertSame('restant', $this->summary(today: '2027-05-21', deposit: null)->overdue);
        $this->assertSame(PaymentState::DepositPaid, $this->summary(paid: 30000, deposit: null)->state);
        $this->assertSame(131500, $this->summary(choice: 'totaal', deposit: null)->depositRequiredCents);
    }

    public function test_paying_in_full_and_late_booking_move_the_deadlines(): void
    {
        $full = $this->summary(choice: 'totaal');
        $this->assertSame(131500, $full->depositRequiredCents);
        $this->assertSame($full->depositDueOn, $full->balanceDueOn);

        // Booked four weeks before departure: the balance is never due before the deposit.
        $late = $this->summary(booked: '2027-06-01 10:00:00', today: '2027-06-02');
        $this->assertSame('2027-06-08', $late->balanceDueOn);

        $this->assertNull($this->summary(departure: null)->balanceDueOn);
    }

    public function test_the_state_follows_the_amounts(): void
    {
        $this->assertSame(PaymentState::Nothing, $this->summary(total: 0)->state);
        $this->assertSame(PaymentState::Open, $this->summary(paid: 1000)->state);
        $this->assertSame(PaymentState::DepositPaid, $this->summary(paid: 27000)->state);
        $this->assertSame(PaymentState::Paid, $this->summary(paid: 131500)->state);
        $this->assertSame(PaymentState::Overpaid, $this->summary(paid: 140000)->state);
        $this->assertTrue(PaymentState::Overpaid->paidInFull());
        $this->assertFalse(PaymentState::DepositPaid->paidInFull());
    }

    public function test_overdue_is_the_deposit_first_then_the_balance_and_never_for_a_cancelled_booking(): void
    {
        $this->assertSame('aanbetaling', $this->summary(today: '2027-01-18')->overdue);
        $this->assertSame('', $this->summary(today: '2027-01-17')->overdue);
        $this->assertSame('restant', $this->summary(paid: 27000, today: '2027-05-21')->overdue);
        $this->assertSame('', $this->summary(paid: 131500, today: '2027-06-30')->overdue);
        $this->assertSame('', $this->summary(status: BookingStatus::Cancelled, today: '2027-06-30')->overdue);
    }

    public function test_the_booking_status_only_moves_forward_from_confirmed_or_deposit_paid(): void
    {
        $this->assertSame(BookingStatus::DepositPaid, $this->summary(paid: 27000)->nextBookingStatus(BookingStatus::Confirmed));
        $this->assertSame(BookingStatus::Paid, $this->summary(paid: 131500)->nextBookingStatus(BookingStatus::Confirmed));
        $this->assertSame(BookingStatus::Paid, $this->summary(paid: 131500)->nextBookingStatus(BookingStatus::DepositPaid));
        $this->assertNull($this->summary(paid: 131500)->nextBookingStatus(BookingStatus::New));
        $this->assertNull($this->summary(paid: 131500)->nextBookingStatus(BookingStatus::Cancelled));
        $this->assertNull($this->summary(paid: 27000)->nextBookingStatus(BookingStatus::DepositPaid));
    }

    public function test_a_status_that_no_longer_fits_the_payments_gives_a_warning(): void
    {
        $this->assertStringContainsString('nog een bedrag open', $this->summary(paid: 1000)->statusMismatch(BookingStatus::Paid));
        $this->assertStringContainsString('niet (meer) voldaan', $this->summary(paid: 1000)->statusMismatch(BookingStatus::DepositPaid));
        $this->assertSame('', $this->summary(paid: 131500)->statusMismatch(BookingStatus::Paid));
        $this->assertSame('', $this->summary(total: 0)->statusMismatch(BookingStatus::Paid));
    }
}
