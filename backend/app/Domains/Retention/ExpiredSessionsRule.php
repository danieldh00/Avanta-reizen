<?php

namespace App\Domains\Retention;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sessions without activity for longer than the session lifetime (config session.lifetime): they can no longer be
 * used, but keep the IP address and browser of the visitor. "Ingelogd blijven" does not depend on these rows.
 */
final class ExpiredSessionsRule implements RetentionRule
{
    public function key(): string
    {
        return 'sessions';
    }

    public function label(): string
    {
        return 'Verlopen sessies (met IP-adres en browser)';
    }

    public function count(CarbonImmutable $now): int
    {
        return $this->expired($now)->count();
    }

    public function purge(CarbonImmutable $now): int
    {
        return $this->expired($now)->delete();
    }

    private function expired(CarbonImmutable $now): Builder
    {
        $lifetimeMinutes = config()->integer('session.lifetime');

        return DB::table('sessions')->where('last_activity', '<', $now->subMinutes($lifetimeMinutes)->getTimestamp());
    }

    public function alwaysRuns(): bool
    {
        return true;
    }
}
