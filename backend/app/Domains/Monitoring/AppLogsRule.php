<?php

namespace App\Domains\Monitoring;

use App\Domains\Retention\RetentionRule;
use App\Domains\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Log book lines older than the set term (Instellingen > Systeem > Logboek, default 30 days), and closed incidents
 * of the monitoring after a year.
 */
final class AppLogsRule implements RetentionRule
{
    private const INCIDENT_MONTHS = 12;

    public function __construct(private readonly SettingsService $settings) {}

    public function key(): string
    {
        return 'app_logs';
    }

    public function label(): string
    {
        return 'Logboek en afgesloten incidenten van de bewaking';
    }

    public function count(CarbonImmutable $now): int
    {
        return $this->logs($now)->count() + $this->incidents($now)->count();
    }

    public function purge(CarbonImmutable $now): int
    {
        return $this->logs($now)->delete() + $this->incidents($now)->delete();
    }

    private function logs(CarbonImmutable $now): Builder
    {
        return DB::table('app_logs')->where('logged_at', '<', $now->subDays((int) $this->settings->get(MonitoringSettings::LOG_RETENTION_DAYS)));
    }

    private function incidents(CarbonImmutable $now): Builder
    {
        return DB::table('monitor_incidents')->whereNotNull('closed_at')->where('closed_at', '<', $now->subMonths(self::INCIDENT_MONTHS));
    }

    /** Technical logs and closed incidents, no personal data: always cleaned up. */
    public function alwaysRuns(): bool
    {
        return true;
    }
}
