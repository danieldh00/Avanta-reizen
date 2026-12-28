<?php

namespace App\Domains\Persons;

use App\Support\Vault\Vault;
use App\Support\Vault\VaultException;
use Closure;

/**
 * The match key of a person: HMAC-SHA256 over the normalised e-mail address and the birth date, with a key derived
 * from the vault (purpose persons:match). Finds the same person without storing the birth date readable. After a
 * key rotation the keys of the previous master keys still match, until the rotation has recomputed them.
 */
final class PersonMatchKey
{
    private const PURPOSE = 'persons:match';

    public function __construct(private readonly Vault $vault) {}

    public function for(string $email, string $birthDate): string
    {
        return self::compute($this->vault->deriveKey(self::PURPOSE), $email, $birthDate);
    }

    /**
     * The current key first, then the keys from before a rotation.
     *
     * @return list<string>
     */
    public function candidates(string $email, string $birthDate): array
    {
        $keys = [$this->for($email, $birthDate)];
        foreach ($this->vault->previousDerivedKeys(self::PURPOSE) as $secret) {
            $keys[] = self::compute($secret, $email, $birthDate);
        }

        return $keys;
    }

    /**
     * Recomputes every match key with the current master key (after a key rotation). A person whose identity block
     * cannot be opened keeps the old key.
     *
     * @param  (Closure(string): mixed)|null  $unreadable  gets the id of a person that was skipped
     * @return int number of changed persons
     */
    public function recomputeAll(?Closure $unreadable = null): int
    {
        $changed = 0;
        // An erased person keeps its emptied key: a new key over empty fields would match other erased persons.
        Person::query()->whereNull('anonymized_at')->select(['id', 'email', 'match_key', PersonBlock::Identity->value])->orderBy('id')
            ->chunkById(200, function ($persons) use (&$changed, $unreadable): void {
                foreach ($persons as $person) {
                    try {
                        $key = $this->for($person->email, $person->birthDate());
                    } catch (VaultException) {
                        $unreadable !== null && $unreadable($person->id);

                        continue;
                    }
                    if ($key !== $person->match_key) {
                        Person::query()->whereKey($person->id)->update(['match_key' => $key]);
                        $changed++;
                    }
                }
            });

        return $changed;
    }

    private static function compute(string $secret, string $email, string $birthDate): string
    {
        $normalised = mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($email)));

        return hash_hmac('sha256', $normalised."\n".trim($birthDate), $secret);
    }
}
