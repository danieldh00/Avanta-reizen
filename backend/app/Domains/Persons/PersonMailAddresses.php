<?php

namespace App\Domains\Persons;

use App\Support\Vault\VaultException;

/**
 * Names and mail addresses of persons for mailings (infobrief): the address of the person and, when the person has
 * guardian data, the address of the parent or guardian from the sealed block. An erased (anonymised) person is left
 * out. The addresses stay in memory of the caller; never log or store them.
 */
final class PersonMailAddresses
{
    /**
     * @param  list<string>  $ids
     * @param  string|null  $guardianOn  only count a parent or guardian when the person is under the guardian age on this
     *                                   day (Y-m-d, the departure); null = whenever there is guardian data
     * @return array<string, array{call_name: string, last_name: string, name: string, email: string, has_guardian: bool, guardian_email: string, guardian_unreadable: bool}>
     */
    public function for(array $ids, ?string $guardianOn = null): array
    {
        if ($ids === []) {
            return [];
        }
        $result = [];
        foreach (Person::query()->whereKey(array_values(array_unique($ids)))->whereNull('anonymized_at')->get() as $person) {
            $callName = $person->call_name !== '' ? $person->call_name : $person->first_names;
            $guardianEmail = '';
            $unreadable = false;
            $hasGuardian = $person->hasBlock(PersonBlock::Guardian) && ($guardianOn === null || $person->needsGuardianOn($guardianOn));
            if ($hasGuardian) {
                try {
                    $guardianEmail = trim($person->block(PersonBlock::Guardian)['guardian_email'] ?? '');
                } catch (VaultException) {
                    // Only the id in the log, never contents.
                    logger()->error('Mail addresses: the guardian block of a person could not be opened.', ['person' => $person->id]);
                    $unreadable = true;
                }
            }
            $result[$person->id] = [
                'call_name' => $callName,
                'last_name' => $person->last_name,
                'name' => trim($callName.' '.$person->last_name),
                'email' => $person->email,
                'has_guardian' => $hasGuardian,
                'guardian_email' => $guardianEmail,
                'guardian_unreadable' => $unreadable,
            ];
        }

        return $result;
    }
}
