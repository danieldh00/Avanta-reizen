<?php

namespace App\Domains\Queue;

use App\Domains\Retention\RetentionRule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Failed jobs older than 30 days: they can hold addresses and the content of a mail (docs/avg/VERWERKINGSREGISTER.md).
 */
final class FailedJobsRule implements RetentionRule
{
    public const RETENTION_DAYS = 30;

    public function key(): string
    {
        return 'failed_jobs';
    }

    public function label(): string
    {
        return 'Mislukte taken ouder dan 30 dagen';
    }

    public function count(CarbonImmutable $now): int
    {
        return $this->expired($now)->count();
    }

    public function purge(CarbonImmutable $now): int
    {
        return $this->expired($now)->delete();
    }

    private function expired(CarbonImmutable $now): Builder
    {
        return DB::table('failed_jobs')->where('failed_at', '<', $now->subDays(self::RETENTION_DAYS));
    }

    public function alwaysRuns(): bool
    {
        return true;
    }
}
