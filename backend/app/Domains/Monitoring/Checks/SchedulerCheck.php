<?php

namespace App\Domains\Monitoring\Checks;

use App\Domains\Monitoring\CheckResult;
use App\Domains\Monitoring\MonitorCheck;
use Illuminate\Support\Facades\Cache;

/**
 * The scheduler: it writes a heartbeat every minute (MonitoringServiceProvider). Without a recent one the nightly
 * clean-up and the monitoring itself do not run.
 */
final class SchedulerCheck implements MonitorCheck
{
    public const HEARTBEAT_KEY = 'monitoring:scheduler-heartbeat';

    private const MAX_AGE_MINUTES = 10;

    public function key(): string
    {
        return 'planner';
    }

    public function label(): string
    {
        return 'Geplande taken (planner)';
    }

    public function run(): CheckResult
    {
        $beat = Cache::get(self::HEARTBEAT_KEY);
        if (! is_int($beat)) {
            return CheckResult::error('De planner heeft nog geen teken van leven gegeven: geplande taken (opschonen, bewaking) lopen niet.');
        }
        if ($beat < now()->subMinutes(self::MAX_AGE_MINUTES)->getTimestamp()) {
            return CheckResult::error('De planner gaf al meer dan '.self::MAX_AGE_MINUTES.' minuten geen teken van leven.');
        }

        return CheckResult::ok('De planner draait.');
    }
}
