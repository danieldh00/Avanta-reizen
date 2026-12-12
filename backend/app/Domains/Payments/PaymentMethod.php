<?php

namespace App\Domains\Payments;

/**
 * How a payment was received. A correction (negative or positive) fixes a mistake, because a payment never changes.
 */
enum PaymentMethod: string
{
    case Bank = 'bank';
    case Ideal = 'ideal';
    case Cash = 'contant';
    case Correction = 'correctie';

    public function label(): string
    {
        return match ($this) {
            self::Bank => 'Bankoverschrijving',
            self::Ideal => 'iDEAL',
            self::Cash => 'Contant',
            self::Correction => 'Correctie',
        };
    }
}
