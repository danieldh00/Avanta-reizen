<?php

namespace App\Domains\Monitoring\Checks;

use App\Domains\Monitoring\BackupStatus;
use App\Domains\Monitoring\CheckResult;
use App\Domains\Monitoring\MonitorCheck;

/**
 * The daily back-up of the database and the photos, and the periodic restore test: a missed day is a warning, a second
 * missed day an error; a failed, overdue or missing restore test is a warning.
 */
final class BackupCheck implements MonitorCheck
{
    private const WARN_AFTER_HOURS = 26;

    private const ERROR_AFTER_HOURS = 50;

    /** The restore test runs after a daily back-up, so it can be a day late; one more day before it is a warning. */
    private const RESTORE_TEST_GRACE_DAYS = 2;

    public function __construct(private readonly BackupStatus $status) {}

    public function key(): string
    {
        return 'back-up';
    }

    public function label(): string
    {
        return 'Back-up en hersteltest';
    }

    public function run(): CheckResult
    {
        if (! $this->status->available()) {
            return CheckResult::off('Op deze installatie draait geen back-upservice.');
        }
        $last = $this->status->lastSuccess();
        if ($last === null) {
            return CheckResult::error('Er is nog geen back-up van het nieuwe CRM, of de stand is niet te lezen.');
        }
        $when = $last->setTimezone('Europe/Amsterdam')->format('d-m-Y H:i');
        if ($last->lt(now()->subHours(self::ERROR_AFTER_HOURS))) {
            return CheckResult::error("De laatste gelukte back-up is van {$when}: al meer dan twee dagen geen nieuwe.");
        }
        if ($this->status->lastAttemptFailed()) {
            return CheckResult::warn("De laatste poging is mislukt; de laatste gelukte back-up is van {$when}.");
        }
        if ($last->lt(now()->subHours(self::WARN_AFTER_HOURS))) {
            return CheckResult::warn("De laatste back-up is van {$when}: de dagelijkse back-up is overgeslagen.");
        }

        return $this->restoreTest($when);
    }

    private function restoreTest(string $when): CheckResult
    {
        $state = $this->status->restoreTestState();
        $finished = $this->status->restoreTestFinished();
        if ($state === 'mislukt') {
            return CheckResult::warn("De back-up van {$when} is gemaakt, maar de laatste hersteltest is mislukt: terugzetten werkt mogelijk niet.");
        }
        $everyDays = max(1, config()->integer('backup.restore_test_every_days'));
        if ($finished !== null && $finished->lt(now()->subDays($everyDays + self::RESTORE_TEST_GRACE_DAYS))) {
            return CheckResult::warn('De laatste hersteltest is van '.$finished->setTimezone('Europe/Amsterdam')->format('d-m-Y').": de test van elke {$everyDays} dagen is overgeslagen.");
        }
        if ($state === null) {
            return CheckResult::warn("De back-up van {$when} is gemaakt, maar er is nog geen uitslag van een hersteltest. De eerste volgt na de eerstvolgende dagelijkse back-up.");
        }
        $test = $state === 'waarschuwing'
            ? 'Hersteltest gelukt, met een groot verschil in aantallen ten opzichte van nu.'
            : 'Hersteltest geslaagd.';

        return CheckResult::ok("Laatste back-up: {$when}. {$test}");
    }
}
