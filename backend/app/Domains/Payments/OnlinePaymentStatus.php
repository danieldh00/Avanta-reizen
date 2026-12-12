<?php

namespace App\Domains\Payments;

/**
 * The state of an online payment: 'starting' is ours (Mollie not called yet), the rest are Mollie's statuses.
 */
enum OnlinePaymentStatus: string
{
    case Starting = 'starting';
    case Open = 'open';
    case Pending = 'pending';
    case Authorized = 'authorized';
    case Paid = 'paid';
    case Canceled = 'canceled';
    case Expired = 'expired';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Starting => 'Wordt gestart',
            self::Open => 'Gestart',
            self::Pending => 'In behandeling',
            self::Authorized => 'Goedgekeurd',
            self::Paid => 'Betaald',
            self::Canceled => 'Afgebroken',
            self::Expired => 'Verlopen',
            self::Failed => 'Mislukt',
        };
    }

    /** Whether Mollie will not change this status any more. */
    public function final(): bool
    {
        return in_array($this, [self::Paid, self::Canceled, self::Expired, self::Failed], true);
    }

    /** The status for a text from Mollie; an unknown text counts as still open. */
    public static function fromMollie(string $status): self
    {
        $known = self::tryFrom($status);

        return $known === null || $known === self::Starting ? self::Open : $known;
    }
}
