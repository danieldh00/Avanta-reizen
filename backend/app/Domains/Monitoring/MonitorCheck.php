<?php

namespace App\Domains\Monitoring;

/**
 * One check of the monitoring. Another domain can add one with `callAfterResolving(MonitorChecks::class, ...)`.
 */
interface MonitorCheck
{
    /** Stable key, also the key of its incidents. */
    public function key(): string;

    /** Dutch name for the screen and the alerts. */
    public function label(): string;

    public function run(): CheckResult;
}
