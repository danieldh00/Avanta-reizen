<?php

namespace App\Domains\Infobrief;

use Illuminate\Console\Command;

/**
 * `infobrief:sweep` (every five minutes): recipients that stayed "bezig" too long become "onzeker", and infobrieven
 * with nothing left to send are closed.
 */
class SweepInfobriefCommand extends Command
{
    protected $signature = 'infobrief:sweep';

    protected $description = 'Sluit infobrieven af en markeer hangende mails als onzeker';

    public function handle(InfobriefSender $sender): int
    {
        $this->info($sender->sweep().' ontvanger(s) op onzeker gezet.');

        return self::SUCCESS;
    }
}
