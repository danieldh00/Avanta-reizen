<?php

namespace App\Domains\Persons;

use App\Domains\Identity\User;
use Illuminate\Validation\ValidationException;

/**
 * Merges a possible duplicate into the person it points to (duplicate_of). Per readable field the user keeps the
 * value of the person that stays (empty: the value of the duplicate) or takes the value of the duplicate. Per sealed
 * block: fill (keep the filled fields, take empty ones from the duplicate; a travel document as a whole), keep or take
 * the duplicate's block. When the two sides of a block contradict each other the user must choose, and a user without
 * the right of that block cannot merge; without a contradiction such a user always fills. An art. 9 consent follows the
 * latest action of either side: after a withdrawal nothing of the block comes back. Consents move along, other duplicates of the removed person then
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
     * @param  array<string, string>  $blockChoices  slug => fill|keep|remove (required for a block that differs)
     * @return array<string, string> slug => the choice applied (or withdrawn), for every block the duplicate had filled (for the audit)
     */
    public function merge(Person $keep, Person $remove, User $user, array $fieldChoices, array $blockChoices): array
    {
        foreach (Person::PLAIN_FIELDS as $name) {
            $kept = $keep->plain($name);
            $removed = $remove->plain($name);
            $keep->setAttribute($name, ($fieldChoices[$name] ?? 'keep') === 'remove' ? $removed : ($kept !== '' ? $kept : $removed));
        }

        $applied = [];
        foreach ($this->compare($keep, $remove) as $slug => $comparison) {
            $choice = $this->choice($comparison, $blockChoices[$slug] ?? null, $user);
            $keep->setBlock($comparison->block, $comparison->result($choice));
            if ($comparison->consentEnded && ($keep->isDirty($comparison->block->value) || $remove->hasBlock($comparison->block))) {
                $applied[$slug] = 'withdrawn';
            } elseif ($remove->hasBlock($comparison->block)) {
                $applied[$slug] = $choice;
            }
        }

        if ($remove->last_activity_at->greaterThan($keep->last_activity_at)) {
            $keep->last_activity_at = $remove->last_activity_at;
        }
        // Saving recomputes the match key when the e-mail address or the birth date came from the duplicate.
        $keep->save();

        PersonsMerged::dispatch($keep->id, $remove->id);
        Consent::query()->where('person_id', $remove->id)->update(['person_id' => $keep->id]);
        $this->endWithdrawnConsents($keep);
        Person::query()->where('duplicate_of', $remove->id)->whereKeyNot($keep->id)->update(['duplicate_of' => $keep->id]);
        $remove->delete();

        return $applied;
    }

    /**
     * Both sides of every block. Opens the blocks: never send the contents on.
     *
     * @return array<string, BlockComparison> by slug
     */
    public function compare(Person $keep, Person $remove): array
    {
        $ended = $this->endedConsents([$keep->id, $remove->id]);
        $result = [];
        foreach (PersonBlock::cases() as $block) {
            $consentEnded = isset($ended[$block->consent()->value ?? '']);
            $result[$block->slug()] = $consentEnded
                ? new BlockComparison($block, [], [], true)
                : new BlockComparison($block, $keep->block($block), $remove->block($block), false);
        }

        return $result;
    }

    private function choice(BlockComparison $comparison, ?string $choice, User $user): string
    {
        $known = in_array($choice, self::BLOCK_CHOICES, true) && $user->hasGlobalPermission($comparison->block->permission()) ? $choice : null;
        if ($comparison->differs() && $known === null) {
            throw ValidationException::withMessages(['blocks' => $user->hasGlobalPermission($comparison->block->permission())
                ? $comparison->block->label().' verschilt tussen de twee deelnemers. Kies welke gegevens blijven.'
                : $comparison->block->label().' verschilt en je hebt geen recht op deze gegevens. Laat iemand met dat recht samenvoegen.']);
        }

        return $known ?? 'fill';
    }

    /**
     * The art. 9 kinds of these persons together whose latest action is a withdrawal, with the moment of it.
     *
     * @param  list<string>  $personIds
     * @return array<string, string> kind => withdrawn_at
     */
    private function endedConsents(array $personIds): array
    {
        $ended = [];
        $rows = Consent::query()->toBase()->whereIn('person_id', $personIds)
            ->whereIn('kind', [ConsentKind::Religion->value, ConsentKind::Health->value])
            ->groupBy('kind')->havingRaw('max(withdrawn_at) >= max(given_at)')->selectRaw('kind, max(withdrawn_at) AS withdrawn_at')->get();
        foreach ($rows as $row) {
            if (is_string($row->kind) && is_string($row->withdrawn_at)) {
                $ended[$row->kind] = $row->withdrawn_at;
            }
        }

        return $ended;
    }

    /** A consent of one side that is still open ends with the later withdrawal of the other side. */
    private function endWithdrawnConsents(Person $keep): void
    {
        foreach ($this->endedConsents([$keep->id]) as $kind => $withdrawnAt) {
            $keep->consents()->where('kind', $kind)->whereNull('withdrawn_at')->update(['withdrawn_at' => $withdrawnAt]);
        }
    }
}
