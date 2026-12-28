<?php

namespace App\Domains\Traveller;

use App\Domains\Persons\PersonDirectory;
use App\Domains\Retention\RecordPurger;
use App\Domains\Retention\RetentionRule;
use App\Domains\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Traveller accounts nobody used for as long as a person is kept (`retention_person_months`, from the last login, or
 * the confirmation or registration without one). An account stays while a person with its e-mail address is still
 * within the term. Sessions and links go with the account.
 */
final class UnusedAccountsRule implements RetentionRule
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly PersonDirectory $persons,
        private readonly RecordPurger $purger,
    ) {}

    public function key(): string
    {
        return 'traveller_accounts';
    }

    public function label(): string
    {
        return 'Ongebruikte reizigersaccounts';
    }

    public function count(CarbonImmutable $now): int
    {
        return $this->purger->count($this->candidates($now));
    }

    public function purge(CarbonImmutable $now): int
    {
        return $this->purger->purge($this->key(), 'customer_accounts', $this->candidates($now),
            fn (string $id): bool => CustomerAccount::query()->whereKey($id)->toBase()->delete() === 1);
    }

    public function alwaysRuns(): bool
    {
        return false;
    }

    private function candidates(CarbonImmutable $now): Builder
    {
        $months = max(1, (int) $this->settings->get('retention_person_months'));

        return DB::table('customer_accounts', 'a')->select('a.id')
            ->whereRaw("(coalesce(a.last_login_at, a.verified_at, a.created_at) AT TIME ZONE 'Europe/Amsterdam')::date + make_interval(months => ?::int) < ?::date",
                [$months, RecordPurger::today($now)])
            ->whereNotIn('a.email', $this->persons->emailsWithinTerm($now));
    }
}
