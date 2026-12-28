<?php

namespace App\Domains\Persons;

use App\Support\Vault\VaultException;
use Closure;

/**
 * A block of a person that cannot be opened (damaged, or sealed with a master key that is no longer set) gives office
 * a clear 409 instead of a server error. The log holds the id of the person, never contents.
 */
final class UnreadableBlock
{
    public const MESSAGE = 'De versleutelde gegevens van deze deelnemer zijn niet te openen. Meld dit bij de beheerder: waarschijnlijk is de hoofdsleutel gewijzigd.';

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return TResult
     */
    public static function guard(string $personId, Closure $work): mixed
    {
        try {
            return $work();
        } catch (VaultException) {
            logger()->error('Persons: a block could not be opened.', ['person' => $personId]);
            abort(409, self::MESSAGE);
        }
    }
}
