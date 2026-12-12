<?php

namespace App\Domains\Contact;

/**
 * Status of a contact message (CHECK contact_messages_status_known): new, or handled by office.
 */
enum MessageStatus: string
{
    case New = 'nieuw';
    case Handled = 'afgehandeld';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Nieuw',
            self::Handled => 'Afgehandeld',
        };
    }
}
