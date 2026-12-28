<?php

namespace App\Domains\Persons;

use App\Domains\Retention\RecordPurger;
use App\Domains\Retention\RetentionRule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * Persons without a trip or activity for a long time (`retention_person_months`): anonymised with their bookings, the
 * same as an erasure on request. The bookings themselves (trip, amounts, status) stay for the books.
 */
final class InactivePersonsRule implements RetentionRule
{
    public function __construct(
        private readonly PersonTerms $terms,
        private readonly RecordPurger $purger,
        private readonly PersonErasure $erasure,
    ) {}

    public function key(): string
    {
        return 'persons_inactive';
    }

    public function label(): string
    {
        return 'Deelnemers zonder reis of activiteit binnen de termijn (worden geanonimiseerd)';
    }

    public function count(CarbonImmutable $now): int
    {
        return $this->purger->count($this->candidates($now));
    }

    public function purge(CarbonImmutable $now): int
    {
        return $this->purger->purge($this->key(), 'persons', $this->candidates($now), function (string $id): bool {
            $this->erasure->erase(Person::query()->findOrFail($id), onRequest: false);

            return true;
        });
    }

    public function alwaysRuns(): bool
    {
        return false;
    }

    private function candidates(CarbonImmutable $now): Builder
    {
        return $this->terms->past('retention_person_months', $now)->select('p.id');
    }
}
