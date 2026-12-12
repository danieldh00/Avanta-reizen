<?php

namespace App\Domains\Retention;

use App\Domains\Settings\SettingsService;
use Illuminate\Console\Command;

/**
 * retention:run: one clean-up round. The schedule passes --if-enabled: with the switch in Instellingen >
 * Bewaartermijnen off, only the technical rules with a fixed term run (sessions, links, audit log, failed jobs), so
 * pausing the personal-data terms never keeps those forever.
 */
class RunRetentionCommand extends Command
{
    protected $signature = 'retention:run {--if-enabled : Only the fixed technical rules when the daily round is switched off}';

    protected $description = 'Ruimt gegevens op die over hun bewaartermijn zijn';

    public function handle(RetentionRunner $runner, SettingsService $settings): int
    {
        $onlyAlways = $this->option('if-enabled') === true && $settings->get(RetentionSettings::ENABLED) !== true;
        if ($onlyAlways) {
            $this->info('Opschonen van persoonsgegevens staat uit (Instellingen > Bewaartermijnen); alleen de vaste technische termijnen lopen.');
        }
        try {
            $run = $runner->run(RetentionRun::TRIGGER_SCHEDULE, null, $onlyAlways);
        } catch (RetentionBusy $busy) {
            $this->warn($busy->getMessage());

            return self::SUCCESS;
        }
        $this->info('Opgeschoond: '.array_sum($run->counts).' records.');

        return $run->failed ? self::FAILURE : self::SUCCESS;
    }
}
