<?php

namespace App\Domains\Identity;

use Illuminate\Hashing\BcryptHasher;

/**
 * The hasher of the application: bcrypt as always, plus the ability to check a password against a hash taken over
 * from the previous CRM (LegacyScrypt). Such a hash always "needs a rehash", so the first successful login replaces it
 * with a bcrypt hash and the slow check never happens twice for the same user.
 */
final class LegacyScryptHasher extends BcryptHasher
{
    /**
     * @param  string|null  $hashedValue
     * @param  array<string, mixed>  $options
     */
    public function check(#[\SensitiveParameter] $value, $hashedValue, array $options = []): bool
    {
        if (is_string($hashedValue) && LegacyScrypt::isLegacy($hashedValue)) {
            return LegacyScrypt::verify($value, $hashedValue);
        }

        return parent::check($value, $hashedValue, $options);
    }

    /**
     * @param  string  $hashedValue
     * @param  array<string, mixed>  $options
     */
    public function needsRehash($hashedValue, array $options = []): bool
    {
        return LegacyScrypt::isLegacy($hashedValue) || parent::needsRehash($hashedValue, $options);
    }
}
