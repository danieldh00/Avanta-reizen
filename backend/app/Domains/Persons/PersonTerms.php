<?php

namespace App\Domains\Persons;

use App\Domains\Retention\RecordPurger;
use App\Domains\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The retention terms of persons. A term counts from the last day of the latest trip or, when later, from the last
 * activity (a new booking, a change by office). A coming trip therefore always keeps the data.
 */
final class PersonTerms
{
    public function __construct(private readonly SettingsService $settings, private readonly PersonBookings $bookings) {}

    /** Known persons as `p` whose last day plus the term lies before today. */
    public function past(string $setting, CarbonImmutable $now): Builder
    {
        return $this->known()->whereRaw(self::END_SQL.' + make_interval(months => ?::int) < ?::date', $this->term($setting, $now));
    }

    /** Known persons as `p` who are still within the term. */
    public function within(string $setting, CarbonImmutable $now): Builder
    {
        return $this->known()->whereRaw(self::END_SQL.' + make_interval(months => ?::int) >= ?::date', $this->term($setting, $now));
    }

    private const END_SQL = "greatest((p.last_activity_at AT TIME ZONE 'Europe/Amsterdam')::date, ends.end_date)";

    private function known(): Builder
    {
        return DB::table('persons', 'p')->leftJoinSub($this->bookings->lastDays(), 'ends', 'ends.person_id', '=', 'p.id')
            ->whereNull('p.anonymized_at');
    }

    /**
     * @return array{int, string}
     */
    private function term(string $setting, CarbonImmutable $now): array
    {
        return [max(1, (int) $this->settings->get($setting)), RecordPurger::today($now)];
    }
}
