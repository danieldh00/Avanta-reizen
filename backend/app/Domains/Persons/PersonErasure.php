<?php

namespace App\Domains\Persons;

use Illuminate\Support\Facades\DB;

/**
 * Anonymises a person (GDPR art. 17 and the retention round): name, address, contact and every sealed block are
 * wiped, the match key can never match again, and duplicates no longer point here. The row and its consents stay as
 * proof of what was agreed; listeners of PersonErased wipe their own copies. Runs in its caller's transaction, with
 * the person locked.
 */
final class PersonErasure
{
    /** The last name of an anonymised person (the same as in the old CRM). */
    public const ANONYMISED_NAME = '(verwijderd)';

    /**
     * @param  bool  $onRequest  false for the retention round: a traveller account that is still used then stays
     */
    public function erase(Person $person, bool $onRequest = true): void
    {
        $formerEmail = $person->email;
        $wiped = array_fill_keys(Person::PLAIN_FIELDS, '');
        $wiped['last_name'] = self::ANONYMISED_NAME;
        foreach (PersonBlock::cases() as $block) {
            $wiped[$block->value] = null;
        }
        // Without the model: the saving hook would compute a match key from the empty fields.
        DB::table('persons')->where('id', $person->id)->update($wiped + [
            'match_key' => 'verwijderd:'.$person->id,
            'duplicate_of' => null,
            'anonymized_at' => now(),
            'updated_at' => now(),
        ]);
        Person::query()->where('duplicate_of', $person->id)->update(['duplicate_of' => null]);
        PersonErased::dispatch($person->id, $formerEmail, $onRequest);
    }
}
