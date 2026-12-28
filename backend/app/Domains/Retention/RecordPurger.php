<?php

namespace App\Domains\Retention;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Handles the records of a retention rule that wipes personal data for good. Every record gets its own transaction:
 * the row is locked and the term is checked again under that lock, so a booking or a change that arrives during the
 * round never loses data. One failing record does not stop the rest. At most MAX_RECORDS per round (and no longer than
 * the RoundBudget), the next night takes the rest; the preview counts up to the same maximum.
 *
 * A rule passes its candidates as a query that selects one column `id`; the same query serves the preview, the
 * search and the check under the lock, so they can never disagree.
 */
final class RecordPurger
{
    public const MAX_RECORDS = 5000;

    private const BATCH = 200;

    public function __construct(private readonly RoundBudget $budget) {}

    /** Today as a date in the Netherlands (Y-m-d): every term counts in whole days there. */
    public static function today(CarbonImmutable $now): string
    {
        return $now->setTimezone('Europe/Amsterdam')->format('Y-m-d');
    }

    public function count(Builder $candidates): int
    {
        return DB::query()->fromSub(self::from($candidates)->limit(self::MAX_RECORDS), 'capped')->count();
    }

    /**
     * @param  string  $rule  key of the rule, for the log
     * @param  string  $table  the table of the records (from the code, never from input)
     * @param  Closure(string): bool  $handle  handles one record; false = not (completely) done, keeps what it did
     *
     * @throws RetentionPartlyFailed when a record failed; the others are done
     */
    public function purge(string $rule, string $table, Builder $candidates, Closure $handle): int
    {
        $done = 0;
        $failed = 0;
        $after = null;
        while ($done + $failed < self::MAX_RECORDS) {
            $batch = self::from($candidates)->when($after !== null, fn (Builder $query) => $query->where('id', '>', $after))
                ->orderBy('id')->limit(min(self::BATCH, self::MAX_RECORDS - $done - $failed))->pluck('id');
            if ($batch->isEmpty()) {
                break;
            }
            foreach ($batch as $id) {
                if ($this->budget->spent()) {
                    break 2;
                }
                $after = $id;
                if (! is_string($id)) {
                    continue;
                }
                try {
                    $outcome = DB::transaction(function () use ($table, $candidates, $handle, $id): ?bool {
                        if (DB::table($table)->where('id', $id)->lockForUpdate()->value('id') === null) {
                            return null;
                        }

                        // A new statement after the lock: it sees what another transaction committed meanwhile.
                        return self::from($candidates)->where('id', $id)->exists() ? $handle($id) : null;
                    });
                } catch (Throwable $error) {
                    $outcome = false;
                    Log::error('Bewaartermijn: record mislukt', ['rule' => $rule, 'id' => $id, 'error' => $error::class]);
                }
                $done += $outcome === true ? 1 : 0;
                $failed += $outcome === false ? 1 : 0;
            }
        }
        if ($failed > 0) {
            throw new RetentionPartlyFailed($done, $failed);
        }

        return $done;
    }

    private static function from(Builder $candidates): Builder
    {
        return DB::query()->fromSub(clone $candidates, 'candidates')->select('id');
    }
}
