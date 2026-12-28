<?php

namespace App\Domains\Identity;

use App\Support\Http\LimitKey;
use Illuminate\Hashing\BcryptHasher;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The hasher of the application: bcrypt as always, plus the ability to check a password against a hash taken over
 * from the previous CRM (LegacyScrypt). Such a hash always "needs a rehash", so the first successful login replaces it
 * with a bcrypt hash and the slow check never happens twice for the same user.
 */
final class LegacyScryptHasher extends BcryptHasher
{
    /**
     * Slow checks per minute per taken-over hash (so per user) and visitor address. One takes about 3 seconds of processor time, so
     * without a ceiling someone who knows the address of such a user could keep the workers busy. Because the ceiling
     * is per hash and address, one targeted user cannot lock out the others, nor the user from another address. Past it a check fails like a wrong password; the user
     * tries again a minute later, and only users that did not log in yet since the move are affected.
     */
    public const SLOW_CHECKS_PER_USER_PER_MINUTE = 4;

    /**
     * Slow checks per minute for the whole server, a wide ceiling that only protects the workers against an attacker
     * who knows many addresses. It is far above what one targeted user can use up (see the per-user ceiling).
     */
    public const SLOW_CHECKS_PER_MINUTE = 60;

    public const LIMIT_KEY = 'legacy-scrypt';

    /**
     * Counter key of one taken-over user as seen from one visitor: hash plus address. A visitor that spends its own
     * slow checks cannot make the real user fail from another address (no targeted lock-out); the server-wide ceiling
     * still protects the workers.
     */
    public static function userKey(string $hashedValue, ?string $ip = null): string
    {
        return self::LIMIT_KEY.':'.sha1($hashedValue).':'.($ip ?? LimitKey::address(request()));
    }

    /**
     * @param  string|null  $hashedValue
     * @param  array<string, mixed>  $options
     */
    public function check(#[\SensitiveParameter] $value, $hashedValue, array $options = []): bool
    {
        if (is_string($hashedValue) && LegacyScrypt::isLegacy($hashedValue)) {
            return RateLimiter::attempt(self::userKey($hashedValue), self::SLOW_CHECKS_PER_USER_PER_MINUTE, fn (): bool => true, 60)
                && RateLimiter::attempt(self::LIMIT_KEY, self::SLOW_CHECKS_PER_MINUTE, fn (): bool => true, 60)
                && LegacyScrypt::verify($value, $hashedValue);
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
