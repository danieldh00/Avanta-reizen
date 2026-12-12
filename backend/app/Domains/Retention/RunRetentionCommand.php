<?php

namespace App\Domains\Retention;

use App\Domains\Settings\SettingsService;
use Illuminate\Console\Command;

/**
 * retention:run: one clean-up round. The schedule passes --if-enabled, so the round is skipped when Instellingen >
 * Bewaartermijnen has the daily round switched off.
 */
class RunRetentionCommand extends Command
{
    protected $signature = 'retention:run {--if-enabled : Skip when the daily round is switched off}';

    protected $description = 'Ruimt gegevens op die over hun bewaartermijn zijn';

    public function handle(RetentionRunner $runner, SettingsService $settings): int
    {
        if ($this->option('if-enabled') === true && $settings->get(RetentionSettings::ENABLED) !== true) {
            $this->info('Dagelijks opschonen staat uit (Instellingen > Bewaartermijnen).');

            return self::SUCCESS;
        }
        try {
            $run = $runner->run(RetentionRun::TRIGGER_SCHEDULE);
        } catch (RetentionBusy $busy) {
            $this->warn($busy->getMessage());

            return self::SUCCESS;
        }
        $this->info('Opgeschoond: '.array_sum($run->counts).' records.');

        return $run->failed ? self::FAILURE : self::SUCCESS;
    }
}
