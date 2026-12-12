<?php

namespace App\Domains\Bookings;

/**
 * Status of a booking (CHECK bookings_status_known) with its fixed transitions: nieuw → bevestigd → aanbetaald →
 * betaald, and from every open status to geannuleerd (no waiting list). A cancelled booking stays cancelled.
 */
enum BookingStatus: string
{
    case New = 'nieuw';
    case Confirmed = 'bevestigd';
    case DepositPaid = 'aanbetaald';
    case Paid = 'betaald';
    case Cancelled = 'geannuleerd';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Nieuw',
            self::Confirmed => 'Bevestigd',
            self::DepositPaid => 'Aanbetaald',
            self::Paid => 'Betaald',
            self::Cancelled => 'Geannuleerd',
        };
    }

    /**
     * @return list<self>
     */
    public function next(): array
    {
        return match ($this) {
            self::New => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::DepositPaid, self::Paid, self::Cancelled],
            self::DepositPaid => [self::Paid, self::Cancelled],
            self::Paid => [self::Cancelled],
            self::Cancelled => [],
        };
    }

    public function canBecome(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }
}
