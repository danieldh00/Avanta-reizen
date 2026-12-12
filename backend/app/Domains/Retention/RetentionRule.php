<?php

namespace App\Domains\Retention;

use Carbon\CarbonImmutable;

/**
 * One retention rule: what is past its retention period at a given moment, and removing or anonymising it. A domain
 * registers its rules in its service provider with `callAfterResolving(RetentionRules::class, ...)`. Both methods
 * look at the same records, so the preview on the screen matches what a round removes.
 */
interface RetentionRule
{
    /** Stable key for the counts of a round (snake_case). */
    public function key(): string;

    /** Dutch description for the screen, e.g. "Verlopen sessies". */
    public function label(): string;

    /** How many records the rule would remove or anonymise now. */
    public function count(CarbonImmutable $now): int;

    /** Removes or anonymises them; returns how many. */
    public function purge(CarbonImmutable $now): int;

    /**
     * True for a technical rule with a fixed term (sessions, links, audit log, failed jobs): it runs every night, also
     * when the switch in Instellingen > Bewaartermijnen is off. False for a rule with a term from the settings, which
     * the switch pauses.
     */
    public function alwaysRuns(): bool;
}
