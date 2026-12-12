<?php

namespace App\Domains\Retention;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Expired links to reset a password or accept an invitation (table password_reset_tokens, shared by the brokers
 * "users" and "invites"). A row is only removed after the longest validity of all brokers, so a valid invitation is
 * never removed early.
 */
final class ExpiredAccountLinksRule implements RetentionRule
{
    public function key(): string
    {
        return 'account_links';
    }

    public function label(): string
    {
        return 'Verlopen links voor wachtwoord en uitnodiging';
    }

    public function count(CarbonImmutable $now): int
    {
        return $this->expired($now)->count();
    }

    public function purge(CarbonImmutable $now): int
    {
        return $this->expired($now)->delete();
    }

    /** Longest validity in minutes of the brokers that use the token table. */
    public static function longestValidityMinutes(): int
    {
        $brokers = config('auth.passwords');
        $minutes = 60;
        foreach (is_array($brokers) ? $brokers : [] as $broker) {
            $expire = is_array($broker) ? ($broker['expire'] ?? 0) : 0;
            $minutes = max($minutes, is_numeric($expire) ? (int) $expire : 0);
        }

        return $minutes;
    }

    private function expired(CarbonImmutable $now): Builder
    {
        return DB::table('password_reset_tokens')->where('created_at', '<', $now->subMinutes(self::longestValidityMinutes()));
    }

    public function alwaysRuns(): bool
    {
        return true;
    }
}
