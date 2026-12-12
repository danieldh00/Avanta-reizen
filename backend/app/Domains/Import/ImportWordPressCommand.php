<?php

namespace App\Domains\Import;

use App\Support\Html\HtmlSanitizer;
use Illuminate\Console\Command;
<<<<<<< HEAD
use RuntimeException;
=======
>>>>>>> d6fc1b6affce09f6c19dc143b39ccfb89eeb04af

/**
 * `avanta:import-wordpress`: takes the content of the old WordPress site into the new tables. Running it again is safe:
 * rows are found back by their old WordPress id; rows imported before stay as they are (changes in the CRM are kept)
 * unless --update is given. --dry-run reads everything and only counts (nothing is written, no photo downloaded).
 */
class ImportWordPressCommand extends Command
{
    protected $signature = 'avanta:import-wordpress
        {--dry-run : Alleen lezen en tellen, niets opslaan}
        {--update : Ook eerder geïmporteerde rijen overschrijven}
        {--without-photos : Geen nieuwe foto\'s downloaden (eerder geïmporteerde foto\'s blijven gekoppeld)}
        {--site=https://www.avantareizen.nl : Adres van de oude site}
        {--cache= : Map voor opgehaalde pagina\'s (standaard storage/app/import-cache)}
        {--delay=500 : Pauze in milliseconden tussen verzoeken aan de site}';

    protected $description = 'Importeert reizen, reisleiders, reistypes en landen, FAQ, lijstkoppen en blogtermen van de oude WordPress-site';

    public function handle(HtmlSanitizer $sanitizer): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $cache = $this->option('cache');
<<<<<<< HEAD
        try {
            $site = new WordPressSite(
                (string) $this->option('site'),
                is_string($cache) && $cache !== '' ? $cache : storage_path('app/import-cache'),
                max(0, (int) $this->option('delay')),
            );
        } catch (RuntimeException $problem) {
            $this->error($problem->getMessage());

            return self::FAILURE;
        }
=======
        $site = new WordPressSite(
            (string) $this->option('site'),
            is_string($cache) && $cache !== '' ? $cache : storage_path('app/import-cache'),
            max(0, (int) $this->option('delay')),
        );
>>>>>>> d6fc1b6affce09f6c19dc143b39ccfb89eeb04af
        $report = new ImportReport;
        $photos = new PhotoImporter($site, $report, $dryRun, (bool) $this->option('without-photos'));
        $context = new ImportContext($site, $photos, new ImportedHtml($site, $photos, $sanitizer), $report, $dryRun, (bool) $this->option('update'));

        $this->info($dryRun ? 'Droogloop: er wordt niets opgeslagen.' : 'Import gestart.');
        (new WordPressImport($context))->run();
        $this->printReport($report);

        return self::SUCCESS;
    }

    private function printReport(ImportReport $report): void
    {
        $outcomes = ['op de site', 'nieuw', 'bijwerken', 'bestaat al', 'overgeslagen', 'mislukt'];
        $rows = [];
        foreach ($report->counts() as $kind => $counts) {
            $rows[] = [$kind, ...array_map(fn (string $outcome): int => $counts[$outcome] ?? 0, $outcomes)];
        }
        $this->table(['Soort', ...$outcomes], $rows);
        $warnings = $report->warnings();
        if ($warnings !== []) {
            $this->warn(count($warnings).' waarschuwing(en):');
            foreach (array_slice($warnings, 0, 100) as $warning) {
                $this->line("  - {$warning}");
            }
        }
    }
}
