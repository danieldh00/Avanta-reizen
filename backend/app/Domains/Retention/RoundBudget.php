<?php

namespace App\Domains\Retention;

/**
 * How long the current round may still take. A round by hand runs inside a web request and must finish (and be
 * recorded) before the web server cuts it off; it stops at the budget and the nightly round, which has none, takes
 * the rest. Shared by the runner and every RecordPurger (singleton).
 */
final class RoundBudget
{
    private ?float $until = null;

    public function start(?int $seconds): void
    {
        $this->until = $seconds === null ? null : microtime(true) + $seconds;
    }

    public function spent(): bool
    {
        return $this->until !== null && microtime(true) >= $this->until;
    }
}
