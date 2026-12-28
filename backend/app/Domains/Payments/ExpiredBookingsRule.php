<?php

namespace App\Domains\Payments;

use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingEnd;
use App\Domains\Retention\RecordPurger;
use App\Domains\Retention\RetentionRule;
use App\Domains\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * Anonymised bookings after the fiscal term (`retention_booking_years`, at least 7 whole calendar years after the year
 * of the last event: the end of the trip, the cancellation or the last payment line, such as a late refund): the
 * booking goes with its history, charges and payments. A booking of a person who is still known stays until that
 * person is anonymised. Lives with the payments, because only they know the date of the last one.
 */
final class ExpiredBookingsRule implements RetentionRule
{
    public function __construct(private readonly SettingsService $settings, private readonly RecordPurger $purger) {}

    public function key(): string
    {
        return 'bookings_expired';
    }

    public function label(): string
    {
        return 'Geanonimiseerde aanmeldingen na de fiscale bewaartermijn';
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
        // Never shorter than the fiscal minimum, whatever the setting holds.
        $years = max(7, (int) $this->settings->get('retention_booking_years'));

        return BookingEnd::query()->select('b.id')->whereNotNull('b.anonymized_at')
            ->whereRaw(
                'extract(year from greatest('.BookingEnd::SQL.', (SELECT max(p.received_on) FROM payments p WHERE p.booking_id = b.id))) + ?::int < extract(year from ?::date)',
                [$years, RecordPurger::today($now)],
            );
    }
}
