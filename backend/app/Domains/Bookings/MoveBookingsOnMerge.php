<?php

namespace App\Domains\Bookings;

use App\Domains\Persons\PersonsMerged;

/**
 * Listener: when a duplicate is merged, its bookings move to the person that stays (inside the merge transaction,
 * before the duplicate is deleted).
 */
final class MoveBookingsOnMerge
{
    public function handle(PersonsMerged $event): void
    {
        Booking::query()->where('person_id', $event->removedId)->update(['person_id' => $event->keptId, 'updated_at' => now()]);
    }
}
