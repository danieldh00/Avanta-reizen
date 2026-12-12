<?php

namespace App\Domains\GoLive;

/**
 * The state of one line of the go-live check.
 */
enum GoLiveState: string
{
    /** In order for the go-live. */
    case Ready = 'klaar';
    /** Must still be done before (or on) the day of the switch. */
    case Open = 'open';
    /** The application cannot judge it; check it yourself. */
    case Manual = 'handmatig';
    /** Only after a stable period in production; does not block the go-live. */
    case Later = 'later';

    public function label(): string
    {
        return match ($this) {
            self::Ready => 'Klaar',
            self::Open => 'Open',
            self::Manual => 'Zelf controleren',
            self::Later => 'Later',
        };
    }
}
