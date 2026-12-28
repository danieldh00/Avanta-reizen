<?php

namespace App\Domains\Users;

use App\Domains\Identity\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/** The rules for the login address of a user, for an invitation and for a change. */
final class UserEmailRules
{
    /** @return list<string|ValidationRule|Unique> */
    public static function for(?User $user = null): array
    {
        $unique = Rule::unique('users', 'email');

        // email:rfc alone accepts an address without a dot in the domain; no mail ever arrives there.
        return ['required', 'string', 'email:rfc', 'regex:/@[^@\s]+\.[^@\s.]{2,}$/', 'max:254', $user === null ? $unique : $unique->ignore($user->id)];
    }
}
