<?php

namespace App\Domains\Persons;

use App\Domains\Identity\User;

/**
 * Merges a possible duplicate into the person it points to (duplicate_of). Per readable field the user keeps the
 * value of the person that stays (empty: the value of the duplicate) or takes the value of the duplicate. Per sealed
 * block: fill (keep the filled fields, take empty ones from the duplicate), keep or take the duplicate's block; a
 * user without the right of a block can only fill. Consents move along, other duplicates of the removed person then
 * point to the person that stays, and the duplicate is deleted. Runs in its caller's transaction.
 */
final class PersonMerger
{
    public const BLOCK_CHOICES = ['fill', 'keep', 'remove'];

    /**
     * Locks the duplicate and the person it points to, in a fixed order (two merges of a pair that point to each other
     * never deadlock). Null when the duplicate no longer exists or is no duplicate (anymore).
     *
     * @return array{duplicate: Person, original: Person}|null
     */
    public function lockPair(string $duplicateId): ?array
    {
        $pointer = Person::query()->whereKey($duplicateId)->value('duplicate_of');
        if (! is_string($pointer)) {
            return null;
        }
        $locked = Person::query()->whereKey([$duplicateId, $pointer])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $duplicate = $locked->get($duplicateId);
        $original = $locked->get($pointer);
        // The marking changed between reading and locking: the caller answers as if the pair is gone.
        if ($duplicate === null || $original === null || $duplicate->duplicate_of !== $pointer) {
            return null;
        }

        return ['duplicate' => $duplicate, 'original' => $original];
    }

    /**
     * @param  array<string, string>  $fieldChoices  name => keep|remove (missing: keep)
     * @param  array<string, string>  $blockChoices  slug => fill|keep|remove (missing or without the right: fill)
     * @return array<string, string> slug => the choice applied, for every block the duplicate had filled (for the audit)
     */
    public function merge(Person $keep, Person $remove, User $user, array $fieldChoices, array $blockChoices): array
    {
        foreach (Person::PLAIN_FIELDS as $name) {
            $kept = $keep->plain($name);
            $removed = $remove->plain($name);
            $keep->setAttribute($name, ($fieldChoices[$name] ?? 'keep') === 'remove' ? $removed : ($kept !== '' ? $kept : $removed));
        }

        $applied = [];
        foreach (PersonBlock::cases() as $block) {
            $choice = $blockChoices[$block->slug()] ?? 'fill';
            if (! in_array($choice, self::BLOCK_CHOICES, true) || ! $user->hasGlobalPermission($block->permission())) {
                $choice = 'fill';
            }
            $kept = $keep->block($block);
            $removed = $remove->block($block);
            $keep->setBlock($block, match ($choice) {
                'keep' => $kept,
                'remove' => $removed,
                default => $kept + $removed,
            });
            if ($remove->hasBlock($block)) {
                $applied[$block->slug()] = $choice;
            }
        }

        if ($remove->last_activity_at->greaterThan($keep->last_activity_at)) {
            $keep->last_activity_at = $remove->last_activity_at;
        }
        // Saving recomputes the match key when the e-mail address or the birth date came from the duplicate.
        $keep->save();

        PersonsMerged::dispatch($keep->id, $remove->id);
        Consent::query()->where('person_id', $remove->id)->update(['person_id' => $keep->id]);
        Person::query()->where('duplicate_of', $remove->id)->whereKeyNot($keep->id)->update(['duplicate_of' => $keep->id]);
        $remove->delete();

        return $applied;
    }
}
