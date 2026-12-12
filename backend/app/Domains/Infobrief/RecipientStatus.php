<?php

namespace App\Domains\Infobrief;

/**
 * The state of one recipient (CHECK infobrief_recipients_status_known). `onzeker` = the mail was being sent when the
 * worker stopped: it may have arrived, so it is never sent again on its own.
 */
enum RecipientStatus: string
{
    case Queued = 'wachtrij';
    case Busy = 'bezig';
    case Sent = 'verzonden';
    case Failed = 'mislukt';
    case Skipped = 'overgeslagen';
    case Uncertain = 'onzeker';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'In de wachtrij',
            self::Busy => 'Bezig',
            self::Sent => 'Verzonden',
            self::Failed => 'Mislukt',
            self::Skipped => 'Overgeslagen',
            self::Uncertain => 'Niet zeker verzonden',
        };
    }
}
