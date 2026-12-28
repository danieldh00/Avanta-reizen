<?php

namespace App\Domains\Bookings;

use App\Domains\Retention\RecordPurger;
use App\Domains\Retention\RetentionRule;
use App\Domains\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * Anonymised bookings after the fiscal term (`retention_booking_years`, at least 7 years after the trip): the booking
 * goes with its history, charges and payments. A booking of a person who is still known stays until that person is
 * anonymised.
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
            ->whereRaw('('.BookingEnd::SQL.') + make_interval(years => ?::int) < ?::date', [$years, RecordPurger::today($now)]);
    }
}
