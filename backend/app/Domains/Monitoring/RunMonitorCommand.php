<?php

namespace App\Domains\Monitoring;

use Illuminate\Console\Command;

/**
 * monitor:run: one round of the monitoring (scheduled every five minutes).
 */
class RunMonitorCommand extends Command
{
    protected $signature = 'monitor:run';

    protected $description = 'Controleert wachtrij, planner, mail, schijf, fouten en opschonen';

    public function handle(MonitorRunner $runner): int
    {
        $round = $runner->run();
        foreach ($round['checks'] as $check) {
            $this->line("{$check['label']}: {$check['state']}");
        }

        return self::SUCCESS;
    }
}
