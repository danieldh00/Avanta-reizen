<?php

namespace App\Domains\Monitoring;

/**
 * Outcome of a monitoring check: in order, a warning, an error, or not applicable.
 */
enum CheckState: string
{
    case Ok = 'ok';
    case Warn = 'warn';
    case Error = 'error';
    case Off = 'uit';

    public function isProblem(): bool
    {
        return $this === self::Warn || $this === self::Error;
    }
}
