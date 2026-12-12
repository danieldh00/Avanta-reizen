<?php

namespace App\Domains\Monitoring\Checks;

use App\Domains\Monitoring\CheckResult;
use App\Domains\Monitoring\MonitorCheck;
use App\Domains\Monitoring\MonitoringSettings;
use App\Domains\Settings\SettingsService;
use Illuminate\Support\Facades\DB;

/**
 * Errors in the log book in the past hour: from the set number on a warning.
 */
final class ErrorsCheck implements MonitorCheck
{
    public function __construct(private readonly SettingsService $settings) {}

    public function key(): string
    {
        return 'fouten';
    }

    public function label(): string
    {
        return 'Fouten in de app';
    }

    public function run(): CheckResult
    {
        $limit = (int) $this->settings->get(MonitoringSettings::ERRORS_PER_HOUR);
        if ($limit === 0) {
            return CheckResult::off('Niet ingesteld.');
        }
        $errors = DB::table('app_logs')
            ->whereIn('level', ['error', 'critical', 'alert', 'emergency'])
            ->where('logged_at', '>=', now()->subHour())
            ->count();
        if ($errors >= $limit) {
            return CheckResult::warn("{$this->count($errors)} in het afgelopen uur (Beheer > Logboek).");
        }

        return CheckResult::ok("{$this->count($errors)} in het afgelopen uur.");
    }

    /** "1 fout" or "3 fouten". */
    private function count(int $errors): string
    {
        return $errors === 1 ? '1 fout' : "{$errors} fouten";
    }
}
