<?php

namespace App\Domains\Payments;

/**
 * The calculated payment status of a booking (never stored).
 */
enum PaymentState: string
{
    case Nothing = 'geen';
    case Open = 'open';
    case DepositPaid = 'aanbetaald';
    case Paid = 'betaald';
    case Overpaid = 'teveel';

    public function label(): string
    {
        return match ($this) {
            self::Nothing => 'Geen bedrag',
            self::Open => 'Open',
            self::DepositPaid => 'Aanbetaald',
            self::Paid => 'Betaald',
            self::Overpaid => 'Te veel betaald',
        };
    }

    public function paidInFull(): bool
    {
        return $this === self::Paid || $this === self::Overpaid;
    }
}
