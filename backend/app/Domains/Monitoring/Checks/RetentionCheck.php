<?php

namespace App\Domains\Monitoring\Checks;

use App\Domains\Monitoring\CheckResult;
use App\Domains\Monitoring\MonitorCheck;
use App\Domains\Retention\RetentionRun;
use App\Domains\Retention\RetentionSettings;
use App\Domains\Settings\SettingsService;

/**
 * The nightly clean-up (bewaartermijnen): the last scheduled round is at most 26 hours old and did not fail.
 */
final class RetentionCheck implements MonitorCheck
{
    private const MAX_AGE_HOURS = 26;

    public function __construct(private readonly SettingsService $settings) {}

    public function key(): string
    {
        return 'opschonen';
    }

    public function label(): string
    {
        return 'Opschonen volgens de bewaartermijnen';
    }

    public function run(): CheckResult
    {
        if ($this->settings->get(RetentionSettings::ENABLED) !== true) {
            return CheckResult::warn('Elke nacht automatisch opschonen staat uit (Instellingen > Bewaartermijnen).');
        }
        $last = RetentionRun::query()->where('trigger', RetentionRun::TRIGGER_SCHEDULE)->orderByDesc('started_at')->first(['started_at', 'failed']);
        if ($last === null) {
            return CheckResult::ok('Nog geen nachtelijke ronde; de eerste volgt vannacht.');
        }
        if ($last->failed) {
            return CheckResult::warn('De laatste nachtelijke ronde is deels mislukt (zie Logboek).');
        }
        if ($last->started_at->lt(now()->subHours(self::MAX_AGE_HOURS))) {
            return CheckResult::warn('De laatste nachtelijke ronde is ouder dan '.self::MAX_AGE_HOURS.' uur.');
        }

        return CheckResult::ok('De laatste nachtelijke ronde is gelukt.');
    }
}
