<?php

namespace App\Domains\Infobrief;

/**
 * Who receives the mail: the participant, or the parent or guardian of a participant under 16.
 */
enum RecipientRole: string
{
    case Participant = 'deelnemer';
    case Guardian = 'ouder_voogd';

    public function label(): string
    {
        return match ($this) {
            self::Participant => 'Deelnemer',
            self::Guardian => 'Ouder of voogd',
        };
    }
}
