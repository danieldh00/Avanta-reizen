<?php

namespace App\Domains\Identity;

/**
 * Read-only overview of users for other domains: only ids and names, never addresses, roles or secrets. Other domains
 * use this instead of the User model (module boundary, docs/ARCHITECTUUR.md).
 */
class UserDirectory
{
    /**
     * Names of the given users in one query. An id without a user (erased, or never a user) is left out.
     *
     * @param  iterable<string|null>  $ids
     * @return array<string, string> name per user id
     */
    public function namesFor(iterable $ids): array
    {
        $unique = [];
        foreach ($ids as $id) {
            if (is_string($id) && $id !== '') {
                $unique[$id] = true;
            }
        }
        if ($unique === []) {
            return [];
        }

        /** @var array<string, string> $names */
        $names = User::query()->whereIn('id', array_keys($unique))->pluck('name', 'id')->all();

        return $names;
    }

    /**
     * All users as id and name, sorted by name (for a filter choice).
     *
     * @return list<array{id: string, name: string}>
     */
    public function all(): array
    {
        $users = User::query()->select(['id', 'name'])->orderBy('name')->orderBy('id')->get()->all();

        return array_values(array_map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name], $users));
    }

    /**
     * The guide profile a user is linked to (a trip leader sees only the departures of that guide), read fresh from the
     * database so a link made during the session counts at once.
     */
    public function guideIdOf(string $userId): ?string
    {
        $guideId = User::query()->whereKey($userId)->value('guide_id');

        return is_string($guideId) ? $guideId : null;
    }
}
