<?php

namespace App\Domains\Payments;

use Illuminate\Console\Command;

/**
 * payments:remind: the daily round of payment reminders (only with Instellingen > Betalingen > Herinneringen on).
 */
class RemindPaymentsCommand extends Command
{
    protected $signature = 'payments:remind';

    protected $description = 'Stuurt betaalherinneringen voor te late termijnen (als de schakelaar aan staat)';

    public function handle(PaymentReminders $reminders): int
    {
        $counts = $reminders->runDaily();
        $this->info($counts['sent'].' herinneringen in de wachtrij gezet, '.$counts['skipped'].' overgeslagen, '.$counts['check'].' te controleren (status past niet bij de betalingen).');

        return self::SUCCESS;
    }
}
