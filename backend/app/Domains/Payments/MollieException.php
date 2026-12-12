<?php

namespace App\Domains\Payments;

use RuntimeException;

/**
 * A failed request to Mollie, with a short code that is safe to show or log (never the key): not_configured,
 * http_<status>, network, invalid_response, invalid_id.
 */
final class MollieException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
