<?php

namespace App\Domains\Persons;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A duplicate was merged into the person that stays. Dispatched inside the merge transaction, before the duplicate
 * is deleted: a listener (bookings, later payments) moves its own rows from the removed id to the kept id.
 */
final class PersonsMerged
{
    use Dispatchable;

    public function __construct(public readonly string $keptId, public readonly string $removedId) {}
}
