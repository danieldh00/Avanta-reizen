<?php

namespace App\Domains\Infobrief;

/**
 * The state of an infobrief (CHECK infobrieven_status_known): a draft can be changed, a sending one is being mailed in
 * the background, a sent one is final.
 */
enum InfobriefStatus: string
{
    case Draft = 'concept';
    case Sending = 'verzenden';
    case Sent = 'verzonden';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Concept',
            self::Sending => 'Wordt verzonden',
            self::Sent => 'Verzonden',
        };
    }
}
