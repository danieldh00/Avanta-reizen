<?php

namespace App\Domains\Import;

use App\Support\Html\HtmlSanitizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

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
        $report = new ImportReport;
        $photos = new PhotoImporter($site, $report, $dryRun, (bool) $this->option('without-photos'));
        $context = new ImportContext($site, $photos, new ImportedHtml($site, $photos, $sanitizer), $report, $dryRun, (bool) $this->option('update'));

        // Two real runs at once would clean up each other's half-finished photos.
        $lock = $dryRun ? null : Cache::lock('wordpress-import', 6 * 3600);
        if ($lock !== null && ! $lock->get()) {
            $this->error('Er loopt al een import. Wacht tot die klaar is; is een eerdere run afgebroken, controleer dat er niets meer draait en geef de lock vrij met: php artisan cache:forget wordpress-import');

            return self::FAILURE;
        }
        try {
            $this->info($dryRun ? 'Droogloop: er wordt niets opgeslagen.' : 'Import gestart.');
            (new WordPressImport($context))->run();
        } finally {
            $lock?->release();
        }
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
