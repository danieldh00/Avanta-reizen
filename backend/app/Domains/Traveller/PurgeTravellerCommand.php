<?php

namespace App\Domains\Traveller;

use Illuminate\Console\Command;

/**
 * `traveller:purge` (daily): removes expired sessions and links, and accounts that were not confirmed within seven days.
 */
class PurgeTravellerCommand extends Command
{
    public const UNCONFIRMED_DAYS = 7;

    protected $signature = 'traveller:purge';

    protected $description = 'Ruim verlopen sessies, links en onbevestigde reizigersaccounts op';

    public function handle(TravellerTokens $tokens): int
    {
        CustomerSession::query()->where('expires_at', '<', now())->delete();
        $tokens->purgeExpired();
        CustomerAccount::query()->whereNull('verified_at')->where('created_at', '<', now()->subDays(self::UNCONFIRMED_DAYS))->delete();
        $this->info('Opgeruimd.');

        return self::SUCCESS;
    }
}
