<?php

namespace App\Domains\Persons;

use App\Domains\Retention\RecordPurger;
use App\Domains\Retention\RetentionRule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Anonymised persons without any booking left: nothing remains to account for, so the empty row goes with its
 * consents. A person whose last booking expires in this round follows here the next night.
 */
final class ErasedPersonsRule implements RetentionRule
{
    public function __construct(private readonly PersonBookings $bookings, private readonly RecordPurger $purger) {}

    public function key(): string
    {
        return 'persons_erased';
    }

    public function label(): string
    {
        return 'Geanonimiseerde deelnemers zonder aanmeldingen';
    }

    public function count(CarbonImmutable $now): int
    {
        return $this->purger->count($this->candidates());
    }

    public function purge(CarbonImmutable $now): int
    {
        return $this->purger->purge($this->key(), 'persons', $this->candidates(),
            fn (string $id): bool => Person::query()->whereKey($id)->toBase()->delete() === 1);
    }

    public function alwaysRuns(): bool
    {
        return false;
    }

    private function candidates(): Builder
    {
        return DB::table('persons', 'p')->leftJoinSub($this->bookings->lastDays(), 'ends', 'ends.person_id', '=', 'p.id')
            ->whereNotNull('p.anonymized_at')->whereNull('ends.person_id')->select('p.id');
    }
}
