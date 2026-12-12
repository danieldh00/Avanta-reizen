<?php

namespace App\Domains\Guides;

/**
 * Read-only overview of the guides for other domains (trips): only id and full name.
 */
final class GuideDirectory
{
    /**
     * The full names of the given guides, keyed by id; an unknown id is left out.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function namesFor(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $names = [];
        foreach (Guide::query()->whereKey(array_values(array_unique($ids)))->get(['id', 'name', 'surname']) as $guide) {
            $names[$guide->id] = trim($guide->name.' '.$guide->surname);
        }

        return $names;
    }

    /**
     * Locks the guide FOR SHARE (inside the caller's transaction) and tells whether it exists.
     */
    public function lockExisting(string $id): bool
    {
        return Guide::query()->whereKey($id)->sharedLock()->exists();
    }
}
