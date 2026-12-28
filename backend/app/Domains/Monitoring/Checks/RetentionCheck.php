<?php

namespace App\Domains\Monitoring\Checks;

use App\Domains\Monitoring\CheckResult;
use App\Domains\Monitoring\MonitorCheck;
use App\Domains\Retention\RetentionRun;
use App\Domains\Retention\RetentionSettings;
use App\Domains\Settings\SettingsService;
use Illuminate\Support\Facades\DB;

/**
 * The nightly clean-up (bewaartermijnen): the last scheduled round is at most 26 hours old and did not fail.
 * Without any round it is fine only on the first day; the oldest line of the audit log tells how long the CRM is in use.
 */
final class RetentionCheck implements MonitorCheck
{
    private const MAX_AGE_HOURS = 26;

    /** A round takes minutes; one without an end after this long was cut off (restart, out of memory). */
    private const MAX_DURATION_MINUTES = 60;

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
        $last = RetentionRun::query()->where('trigger', RetentionRun::TRIGGER_SCHEDULE)->orderByDesc('started_at')->first(['started_at', 'finished_at', 'failed']);
        if ($last === null) {
            if (DB::table('audit_log')->where('occurred_at', '<', now()->subHours(self::MAX_AGE_HOURS))->exists()) {
                return CheckResult::warn('Er is nog nooit een nachtelijke ronde geweest. Draait de planner (scheduler) op de server?');
            }

            return CheckResult::ok('Nog geen nachtelijke ronde; de eerste volgt vannacht.');
        }
        if ($last->failed) {
            return CheckResult::warn('De laatste nachtelijke ronde is deels mislukt (zie Logboek).');
        }
        if ($last->finished_at === null && $last->started_at->lt(now()->subMinutes(self::MAX_DURATION_MINUTES))) {
            return CheckResult::warn('De laatste nachtelijke ronde is niet afgemaakt (onderbroken); wat daarna kwam is niet opgeschoond.');
        }
        if ($last->started_at->lt(now()->subHours(self::MAX_AGE_HOURS))) {
            return CheckResult::warn('De laatste nachtelijke ronde is ouder dan '.self::MAX_AGE_HOURS.' uur.');
        }

        return CheckResult::ok('De laatste nachtelijke ronde is gelukt.');
    }
}
