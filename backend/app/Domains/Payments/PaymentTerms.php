<?php

namespace App\Domains\Payments;

/**
 * The payment terms from the settings: the deposit is due this many days after booking, the balance this many days
 * before departure.
 */
final readonly class PaymentTerms
{
    public function __construct(public int $depositDays, public int $balanceDaysBefore) {}
}
