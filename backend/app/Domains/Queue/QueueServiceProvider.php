<?php

namespace App\Domains\Queue;

use App\Domains\Audit\AuditLabels;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * The queue screen (Beheer > Wachtrij): its throttle and audit labels, and the retention of failed jobs: they can hold
 * addresses and the content of a mail, so they are removed after 30 days (docs/avg/VERWERKINGSREGISTER.md).
 */
class QueueServiceProvider extends ServiceProvider
{
    public const FAILED_JOB_RETENTION_HOURS = 30 * 24;

    public function boot(): void
    {
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule
            ->command('queue:prune-failed', ['--hours' => self::FAILED_JOB_RETENTION_HOURS])
            ->dailyAt('03:40')
            ->timezone('Europe/Amsterdam'));
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels->actions([
            'queue.retried' => 'Mislukte taak opnieuw geprobeerd',
            'queue.forgotten' => 'Mislukte taak verwijderd',
        ]));
        RateLimiter::for('queue', fn (Request $request): Limit => Limit::perMinute(60)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
    }
}
