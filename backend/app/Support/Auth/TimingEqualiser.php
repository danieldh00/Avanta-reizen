<?php

namespace App\Support\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/**
 * Makes a login with an unknown address cost the same as one with a wrong password: one hash check. The hash to
 * compare with is made once per cost setting and kept in the cache: under php-fpm every request starts with an empty
 * application, so a hash kept in memory would be made again each time and an unknown address would take twice as long.
 */
final class TimingEqualiser
{
    /** Does the work of one password check; the outcome means nothing. */
    public static function check(string $password): void
    {
        $rounds = config('hashing.bcrypt.rounds');
        $key = 'timing-equaliser:'.(is_scalar($rounds) ? (string) $rounds : 'default');
        $hash = Cache::get($key);
        if (! is_string($hash)) {
            $hash = Hash::make(bin2hex(random_bytes(16)));
            Cache::forever($key, $hash);
        }
        Hash::check($password, $hash);
    }
}
