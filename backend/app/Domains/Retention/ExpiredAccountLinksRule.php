<?php

namespace App\Domains\Retention;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Expired links to reset a password (password_reset_tokens, one hour) or accept an invitation (invite_tokens, 72
 * hours), each after the validity of its own broker.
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
        return array_sum(array_map(fn (Builder $expired): int => $expired->count(), $this->expired($now)));
    }

    public function purge(CarbonImmutable $now): int
    {
        return array_sum(array_map(fn (Builder $expired): int => $expired->delete(), $this->expired($now)));
    }

    public function alwaysRuns(): bool
    {
        return true;
    }

    /**
     * The expired rows per token table. A table used by more than one broker counts with the longest validity, so a
     * valid link is never removed early.
     *
     * @return list<Builder>
     */
    private function expired(CarbonImmutable $now): array
    {
        $minutes = [];
        $brokers = config('auth.passwords');
        foreach (is_array($brokers) ? $brokers : [] as $broker) {
            $table = is_array($broker) ? ($broker['table'] ?? null) : null;
            $expire = is_array($broker) ? ($broker['expire'] ?? null) : null;
            if (is_string($table)) {
                $minutes[$table] = max($minutes[$table] ?? 60, is_numeric($expire) ? (int) $expire : 60);
            }
        }

        return array_map(
            fn (string $table): Builder => DB::table($table)->where('created_at', '<', $now->subMinutes($minutes[$table])),
            array_keys($minutes),
        );
    }
}
