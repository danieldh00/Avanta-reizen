<?php

namespace App\Domains\Payments;

use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingEnd;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Retention\RecordPurger;
use App\Domains\Retention\RetentionRule;
use App\Domains\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * Cancelled bookings on which nothing was ever paid, some months after the cancellation (`retention_cancelled_months`):
 * the whole booking goes. "Never paid" is strict: no payment line at all (also none that a correction took back), no
 * paid online payment and never the status deposit paid or paid. Anything else stays for the books. Lives with the
 * payments, because only they know whether something was paid.
 */
final class UnpaidCancelledBookingsRule implements RetentionRule
{
    public function __construct(private readonly SettingsService $settings, private readonly RecordPurger $purger) {}

    public function key(): string
    {
        return 'bookings_cancelled';
    }

    public function label(): string
    {
        return 'Geannuleerde aanmeldingen zonder betaling';
    }

    public function count(CarbonImmutable $now): int
    {
        return $this->purger->count($this->candidates($now));
    }

    public function purge(CarbonImmutable $now): int
    {
        return $this->purger->purge($this->key(), 'bookings', $this->candidates($now),
            fn (string $id): bool => Booking::query()->whereKey($id)->toBase()->delete() === 1);
    }

    public function alwaysRuns(): bool
    {
        return false;
    }

    private function candidates(CarbonImmutable $now): Builder
    {
        $months = max(1, (int) $this->settings->get('retention_cancelled_months'));
        $paidStatuses = [BookingStatus::DepositPaid->value, BookingStatus::Paid->value];

        return BookingEnd::query()->select('b.id')->where('b.status', BookingStatus::Cancelled->value)
            ->whereRaw(BookingEnd::CANCELLED_SQL.' + make_interval(months => ?::int) < ?::date', [$months, RecordPurger::today($now)])
            ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('payments')->whereColumn('payments.booking_id', 'b.id'))
            ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('online_payments')->whereColumn('online_payments.booking_id', 'b.id')
                ->whereIn('online_payments.status', [OnlinePaymentStatus::Paid->value, OnlinePaymentStatus::Authorized->value]))
            ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('booking_events')->whereColumn('booking_events.booking_id', 'b.id')
                ->where(fn (Builder $either) => $either->whereIn('to_status', $paidStatuses)->orWhereIn('from_status', $paidStatuses)));
    }
}
