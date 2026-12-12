<?php

namespace App\Domains\Queue;

use App\Domains\Audit\AuditLabels;
use App\Domains\Retention\RetentionRules;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * The queue screen (Beheer > Wachtrij): its throttle and audit labels, and the retention of failed jobs: they can hold
 * addresses and the content of a mail, so the nightly retention round removes them after 30 days (FailedJobsRule).
 */
class QueueServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(RetentionRules::class, fn (RetentionRules $rules) => $rules->add(new FailedJobsRule));
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels->actions([
            'queue.retried' => 'Mislukte taak opnieuw geprobeerd',
            'queue.forgotten' => 'Mislukte taak verwijderd',
        ]));
        RateLimiter::for('queue', fn (Request $request): Limit => Limit::perMinute(60)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
    }
}
