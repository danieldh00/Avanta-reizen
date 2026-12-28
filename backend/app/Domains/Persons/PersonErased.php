<?php

namespace App\Domains\Persons;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A person was anonymised, on request (GDPR art. 17) or by the retention round (`onRequest` false). Dispatched inside the erase transaction: a listener wipes the
 * personal data it keeps itself (bookings, the traveller account with the old e-mail address).
 */
final class PersonErased
{
    use Dispatchable;

    public function __construct(public readonly string $personId, public readonly string $formerEmail, public readonly bool $onRequest = true) {}
}
