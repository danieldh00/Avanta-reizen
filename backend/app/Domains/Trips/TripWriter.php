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
        self::checkConsistency($trip);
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
     * Rules over more fields, checked on the locked trip with the new values, so two requests that each pass the
     * form check cannot together save an online trip without a guide (the database checks that one too).
     */
    private static function checkConsistency(Trip $trip): void
    {
        $errors = [];
        if ($trip->published && $trip->guide_id === null) {
            $errors['guide_id'] = 'Kies een reisleider voordat de reis online gaat.';
        }
        if ($trip->price_cents !== null && $trip->deposit_cents !== null && $trip->deposit_cents > $trip->price_cents) {
            $errors['deposit_cents'] = 'De aanbetaling kan niet hoger zijn dan de prijs.';
        }
        if ($trip->price_cents !== null && $trip->old_price_cents !== null && $trip->old_price_cents <= $trip->price_cents) {
            $errors['old_price_cents'] = 'De oude prijs moet hoger zijn dan de prijs.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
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
