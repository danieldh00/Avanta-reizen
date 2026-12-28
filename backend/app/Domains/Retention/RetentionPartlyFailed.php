<?php

namespace App\Domains\Retention;

use RuntimeException;

/**
 * Some records of a rule could not be handled; the others were. The runner stores what was done and marks the round
 * as failed. The ids of the failed records are in the log (RecordPurger), never in this message.
 */
final class RetentionPartlyFailed extends RuntimeException
{
    public function __construct(public readonly int $done, public readonly int $failed)
    {
        parent::__construct("Handled {$done} records, {$failed} failed.");
    }
}
