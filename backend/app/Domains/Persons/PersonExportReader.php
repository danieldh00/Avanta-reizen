<?php

namespace App\Domains\Persons;

use App\Support\Vault\VaultException;

/**
 * Reads persons for a bulk export (participant lists): the readable fields plus the sealed blocks the caller asks
 * for, one query for the persons and one for the consents. A block with an art. 9 consent that is missing or
 * withdrawn is replaced by a note, a block that cannot be opened by another note: a partial export never passes for
 * a complete one. Never audits or logs values; the caller audits the export.
 */
final class PersonExportReader
{
    public const NO_CONSENT = '(geen toestemming)';

    public const UNREADABLE = '(niet te openen)';

    /**
     * @param  list<string>  $ids
     * @param  list<PersonBlock>  $blocks
     * @param  string  $guardianOn  the departure (Y-m-d): parent or guardian only of who is under the guardian age then
     * @return array<string, array{plain: array<string, string>, blocks: array<string, array<string, string>|string|null>}>
     *                                                                                                                      per person id; a block is its fields, a note, or null when the person holds nothing in it
     */
    public function read(array $ids, array $blocks, string $guardianOn): array
    {
        if ($ids === []) {
            return [];
        }
        $withdrawn = $this->consented(array_values(array_unique($ids)));
        $result = [];
        foreach (Person::query()->whereKey(array_values(array_unique($ids)))->get() as $person) {
            $opened = [];
            foreach ($blocks as $block) {
                $opened[$block->value] = $block === PersonBlock::Guardian && ! $person->needsGuardianOn($guardianOn)
                    ? null : $this->open($person, $block, $withdrawn[$person->id] ?? []);
            }
            $plain = [];
            foreach (Person::PLAIN_FIELDS as $name) {
                $plain[$name] = $person->plain($name);
            }
            $result[$person->id] = ['plain' => $plain, 'blocks' => $opened];
        }

        return $result;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, list<string>> person id => art. 9 consent kinds that are active
     */
    private function consented(array $ids): array
    {
        $active = [];
        $kinds = [ConsentKind::Religion->value, ConsentKind::Health->value];
        foreach (Consent::query()->toBase()->whereIn('person_id', $ids)->whereIn('kind', $kinds)->whereNull('withdrawn_at')
            ->get(['person_id', 'kind']) as $row) {
            if (is_string($row->person_id) && is_string($row->kind)) {
                $active[$row->person_id][] = $row->kind;
            }
        }

        return $active;
    }

    /**
     * @param  list<string>  $activeKinds
     * @return array<string, string>|string|null
     */
    private function open(Person $person, PersonBlock $block, array $activeKinds): array|string|null
    {
        if (! $person->hasBlock($block)) {
            return null;
        }
        $consent = $block->consent();
        if ($consent !== null && ! in_array($consent->value, $activeKinds, true)) {
            return self::NO_CONSENT;
        }
        try {
            return $person->block($block);
        } catch (VaultException) {
            // Only the id in the log, never contents.
            logger()->error('Participant list: a block could not be opened.', ['person' => $person->id, 'block' => $block->value]);

            return self::UNREADABLE;
        }
    }
}
