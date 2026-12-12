<?php

namespace App\Domains\Monitoring\Checks;

use App\Domains\Monitoring\CheckResult;
use App\Domains\Monitoring\MonitorCheck;
use Illuminate\Support\Facades\DB;

/**
 * The queue: a job that waits too long means the worker is not running (no mail goes out); failed jobs are a warning.
 */
final class QueueCheck implements MonitorCheck
{
    /** A job may wait this long before the worker counts as stopped. */
    public const MAX_WAIT_MINUTES = 15;

    public function key(): string
    {
        return 'wachtrij';
    }

    public function label(): string
    {
        return 'Wachtrij en mail in de achtergrond';
    }

    public function run(): CheckResult
    {
        if (config('queue.default') === 'sync') {
            return CheckResult::off('Taken lopen direct mee (geen wachtrij ingesteld).');
        }
        $oldest = DB::table('jobs')->whereNull('reserved_at')->min('available_at');
        if (is_numeric($oldest) && (int) $oldest < now()->subMinutes(self::MAX_WAIT_MINUTES)->getTimestamp()) {
            return CheckResult::error('Er wachten taken langer dan '.self::MAX_WAIT_MINUTES.' minuten: de achtergrond (worker) draait niet. Er gaat geen mail weg.');
        }
        $failed = DB::table('failed_jobs')->count();
        if ($failed > 0) {
            return CheckResult::warn("{$failed} mislukte ".($failed === 1 ? 'taak' : 'taken').' in de wachtrij (Beheer > Wachtrij).');
        }

        return CheckResult::ok('De achtergrond verwerkt de taken.');
    }
}
