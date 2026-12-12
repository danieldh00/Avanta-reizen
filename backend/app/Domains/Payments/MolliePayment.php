<?php

namespace App\Domains\Payments;

/**
 * What Mollie reports about a payment. Only what we need: nothing of this is trusted before it matches our own line.
 */
final readonly class MolliePayment
{
    public function __construct(
        public string $id,
        public string $status,
        public ?int $amountCents,
        public ?string $paidAt,
        public ?string $bookingId,
        public ?string $lineId = null,
    ) {}
}
