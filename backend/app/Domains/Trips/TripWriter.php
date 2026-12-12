<?php

namespace App\Domains\Trips;

use App\Domains\Guides\GuideDirectory;
use Illuminate\Validation\ValidationException;

/**
 * Saves the fields and categories of a trip inside the caller's transaction: locks the chosen guide and categories
 * FOR SHARE so they cannot be deleted between the check and the save, and replaces the category links.
 */
final class TripWriter
{
    public function __construct(private readonly GuideDirectory $guides) {}

    /**
     * Fills and saves the trip; tells which fields changed (names only, for the audit).
     *
     * @param  array<string, mixed>  $values
     * @param  list<string>|null  $categoryIds  null = leave the categories as they are
     * @return list<string>
     */
    public function save(Trip $trip, array $values, ?array $categoryIds): array
    {
        $trip->fill($values);
        if ($trip->isDirty('guide_id') && is_string($trip->guide_id) && ! $this->guides->lockExisting($trip->guide_id)) {
            throw ValidationException::withMessages(['guide_id' => 'Deze reisleider bestaat niet (meer).']);
        }
        $changed = array_keys($trip->getDirty());
        if ($changed !== [] || ! $trip->exists) {
            $trip->save();
        }
        if ($categoryIds !== null && $this->replaceCategories($trip, $categoryIds)) {
            $changed[] = 'categories';
            $trip->touch();
        }

        return $changed;
    }

    /**
     * @param  list<string>  $categoryIds
     */
    private function replaceCategories(Trip $trip, array $categoryIds): bool
    {
        // FOR SHARE cannot be combined with count(), so the ids are fetched and counted here.
        $found = TripCategory::query()->whereKey($categoryIds)->sharedLock()->get(['id']);
        if (count($found) !== count($categoryIds)) {
            throw ValidationException::withMessages(['category_ids' => 'Kies alleen categorieën uit de lijst.']);
        }
        $sync = $trip->categories()->sync($categoryIds);

        return $sync['attached'] !== [] || $sync['detached'] !== [];
    }
}
