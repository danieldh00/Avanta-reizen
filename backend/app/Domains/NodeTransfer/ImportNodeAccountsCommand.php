<?php

namespace App\Domains\NodeTransfer;

use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * avanta:import-node-accounts: takes the users (with password and two-factor) and the settings of the previous CRM
 * over, from the fixed server task that pipes the export tool of the old app into this command. Read the document
 * from standard input (or `--file` in tests), show counts, write nothing with `--dry-run`. Prints counts and setting
 * keys only, never a value; the document with the secrets is never written to disk.
 */
class ImportNodeAccountsCommand extends Command
{
    /** More than any real export (a few dozen users and settings); a hostile or broken pipe cannot fill memory. */
    private const MAX_BYTES = 5_000_000;

    protected $signature = 'avanta:import-node-accounts
        {--dry-run : Only count what would happen, write nothing}
        {--overwrite : Also replace users that already exist and settings that were changed here (default: leave them alone)}
        {--file= : Read the document from this file instead of standard input}';

    protected $description = 'Take users, passwords, two-factor and settings over from the previous CRM';

    public function handle(NodeAccountImporter $importer): int
    {
        $source = $this->option('file');
        $stream = is_string($source) && $source !== '' ? @fopen($source, 'rb') : STDIN;
        $json = is_resource($stream) ? stream_get_contents($stream, self::MAX_BYTES + 1) : false;
        if (! is_string($json) || $json === '' || strlen($json) > self::MAX_BYTES) {
            $this->error('Geen bruikbare invoer: het exporthulpmiddel van het oude CRM moet het document sturen.');

            return self::FAILURE;
        }
        try {
            $payload = NodePayload::fromJson($json);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $report = $importer->run($payload, ! $dryRun, (bool) $this->option('overwrite'));
        $this->show($report, $dryRun);

        return self::SUCCESS;
    }

    private function show(NodeTransferReport $report, bool $dryRun): void
    {
        $this->info($dryRun ? 'Droogloop: er is niets opgeslagen.' : 'Overgezet uit het oude CRM.');
        $verb = $dryRun ? 'zouden worden' : 'zijn';
        $this->line("Gebruikers: {$report->created} {$verb} aangemaakt, {$report->updated} bijgewerkt, {$report->existing} bestonden al (ongewijzigd), {$report->rejected} onbruikbaar.");
        $this->line("Met tweestapsverificatie: {$report->withTwoFactor} (zelfde authenticator-app; herstelcodes moeten opnieuw gemaakt worden).");
        if ($report->guideMissing > 0) {
            $this->warn("{$report->guideMissing} reisleider(s) zonder reisleiderprofiel hier: draai eerst de WordPress-import en dit commando daarna opnieuw; het profiel wordt dan alsnog gekoppeld.");
        }
        if ($report->guideLinked > 0) {
            $this->line("Bestaande reisleiders aan hun profiel gekoppeld: {$report->guideLinked}.");
        }
        $saved = count($report->settingsSaved);
        $this->line("Instellingen: {$saved} {$verb} opgeslagen, {$report->settingsUnchanged} waren al gelijk.");
        if ($report->settingsSaved !== []) {
            $this->line(($dryRun ? 'Zouden worden overgenomen: ' : 'Overgenomen: ').implode(', ', $report->settingsSaved).'.');
        }
        if ($report->settingsKept !== []) {
            $this->warn('In het nieuwe CRM al ingesteld op een andere waarde (blijft staan): '.implode(', ', $report->settingsKept).'.');
        }
        if ($report->settingsUnknown !== []) {
            $this->line('Zonder tegenhanger in het nieuwe CRM (niet overgezet): '.implode(', ', $report->settingsUnknown).'.');
        }
        if ($report->settingsInvalid !== []) {
            $this->warn('Waarde past niet bij de regels van het nieuwe CRM (niet overgezet): '.implode(', ', $report->settingsInvalid).'.');
        }
    }
}
