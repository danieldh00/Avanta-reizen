<?php

namespace App\Domains\Payments;

use App\Domains\Bookings\BookingConfirmed;

/**
 * Listener: a booking that was paid before office confirmed it moves on to aanbetaald or betaald, in the transaction
 * of the confirmation.
 */
final class AdvanceConfirmedBooking
{
    public function __construct(private readonly PaymentLedger $ledger) {}

    public function handle(BookingConfirmed $event): void
    {
        $this->ledger->advance($event->booking, $event->actorId, 'Automatisch na het bevestigen: er was al betaald.');
    }
}
