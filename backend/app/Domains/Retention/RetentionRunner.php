<?php

namespace App\Domains\Retention;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs every retention rule once and records the round with its counts. One round at a time (cache lock); a rule that
 * fails (completely or for some records) is logged by its key and marks the round as failed, the other rules still run.
 */
class RetentionRunner
{
    /** Rounds kept for the overview on the screen. */
    public const KEEP_RUNS = 100;

    private const LOCK_SECONDS = 1800;

    public function __construct(private readonly RetentionRules $rules, private readonly RoundBudget $budget) {}

    /**
     * @param  bool  $onlyAlways  only the rules that run even when the switch is off (alwaysRuns())
     * @param  int|null  $seconds  stop wiping records after this time (a round inside a web request)
     * @param  (Closure(RetentionRun): void)|null  $started  called before anything is wiped
     *
     * @throws RetentionBusy when another round holds the lock
     */
    public function run(string $trigger, ?string $actorId = null, bool $onlyAlways = false, ?int $seconds = null, ?Closure $started = null): RetentionRun
    {
        $lock = Cache::lock('retention:run', self::LOCK_SECONDS);
        if (! $lock->get()) {
            throw new RetentionBusy('Er loopt al een opschoonronde.');
        }
        try {
            $this->budget->start($seconds);

            return $this->round($trigger, $actorId, $onlyAlways, $started);
        } finally {
            $this->budget->start(null);
            $lock->release();
        }
    }

    /**
     * The preview: per rule its key, label and how many records a round would handle now.
     *
     * @return list<array{key: string, label: string, count: int}>
     */
    public function preview(): array
    {
        $now = CarbonImmutable::now();

        return array_map(fn (RetentionRule $rule): array => [
            'key' => $rule->key(),
            'label' => $rule->label(),
            'count' => $rule->count($now),
        ], $this->rules->all());
    }

    private function round(string $trigger, ?string $actorId, bool $onlyAlways, ?Closure $started): RetentionRun
    {
        $now = CarbonImmutable::now();
        $run = RetentionRun::create(['trigger' => $trigger, 'actor_id' => $actorId, 'started_at' => $now]);
        if ($started !== null) {
            $started($run);
        }
        $counts = [];
        $failed = false;
        foreach ($this->rules->all() as $rule) {
            if ($onlyAlways && ! $rule->alwaysRuns()) {
                continue;
            }
            try {
                $counts[$rule->key()] = $rule->purge($now);
            } catch (RetentionPartlyFailed $partly) {
                // The failed records are already in the log, with their id.
                $failed = true;
                $counts[$rule->key()] = $partly->done;
                Log::error('Bewaartermijn deels mislukt', ['rule' => $rule->key(), 'failed' => $partly->failed]);
            } catch (Throwable $error) {
                $failed = true;
                Log::error('Bewaartermijn mislukt', ['rule' => $rule->key(), 'error' => $error::class]);
            }
        }
        $run->forceFill(['counts' => $counts, 'failed' => $failed, 'finished_at' => CarbonImmutable::now()])->save();
        $this->pruneOldRuns();

        return $run;
    }

    private function pruneOldRuns(): void
    {
        $keep = RetentionRun::query()->orderByDesc('started_at')->limit(self::KEEP_RUNS)->pluck('id');
        RetentionRun::query()->whereNotIn('id', $keep)->delete();
    }
}
