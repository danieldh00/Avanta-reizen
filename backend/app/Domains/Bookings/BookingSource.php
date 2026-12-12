<?php

namespace App\Domains\Bookings;

/**
 * How a booking came in (CHECK bookings_source_known): the public form, or entered by office.
 */
enum BookingSource: string
{
    case Form = 'formulier';
    case Phone = 'telefoon';
    case Paper = 'papier';
    case Mail = 'mail';
    case InPerson = 'persoonlijk';

    public function label(): string
    {
        return match ($this) {
            self::Form => 'Aanmeldformulier',
            self::Phone => 'Telefonisch',
            self::Paper => 'Papieren formulier',
            self::Mail => 'Per e-mail',
            self::InPerson => 'Persoonlijk',
        };
    }

    /**
     * The sources office can choose when entering a booking.
     *
     * @return list<self>
     */
    public static function manual(): array
    {
        return [self::Phone, self::Paper, self::Mail, self::InPerson];
    }
}
