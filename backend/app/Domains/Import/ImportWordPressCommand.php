<?php

namespace App\Domains\Import;

use App\Support\Html\HtmlSanitizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * `avanta:import-wordpress`: takes the content of the old WordPress site into the new tables. Running it again is safe:
 * rows are found back by their old WordPress id; rows nobody touched follow the old site, rows changed in the CRM stay
 * as they are (unless --update) and rows deleted in the CRM stay away (ImportLedger). --dry-run reads everything and only
 * counts (nothing is written, no photo downloaded). The exit code is a failure when too much could not be read.
 */
class ImportWordPressCommand extends Command
{
    /** Name of the lock between two real runs. */
    public const LOCK = 'wordpress-import';

    private const MAX_WARNINGS = 100;

    protected $signature = 'avanta:import-wordpress
        {--dry-run : Alleen lezen en tellen, niets opslaan}
        {--update : Ook reizen, reisleiders en andere inhoud overschrijven die in het CRM zijn aangepast}
        {--without-photos : Geen nieuwe foto\'s downloaden (eerder geïmporteerde foto\'s blijven gekoppeld)}
        {--site=https://www.avantareizen.nl : Adres van de oude site}
        {--cache= : Bewaar en hergebruik opgehaalde pagina\'s in deze map (standaard leest elke run de site opnieuw)}
        {--delay=500 : Pauze in milliseconden tussen verzoeken aan de site}';

    protected $description = 'Importeert reizen, reisleiders, reistypes en landen, FAQ, lijstkoppen en blogtermen van de oude WordPress-site';

    public function handle(HtmlSanitizer $sanitizer): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $keptCache = $this->option('cache');
        $keepsCache = is_string($keptCache) && $keptCache !== '';
        // Without --cache a folder of its own, removed afterwards: a page is fetched once per run, never from an older run.
        $cache = $keepsCache ? $keptCache : storage_path('app/import-cache/'.Str::uuid7());
        try {
            $site = new WordPressSite(
                (string) $this->option('site'),
                $cache,
                max(0, (int) $this->option('delay')),
            );
        } catch (RuntimeException $problem) {
            $this->error($problem->getMessage());

            return self::FAILURE;
        }
        $report = new ImportReport;
        $photos = new PhotoImporter($site, $report, $dryRun, (bool) $this->option('without-photos'));
        $update = (bool) $this->option('update');
        $context = new ImportContext($site, $photos, new ImportedHtml($site, $photos, $sanitizer, $report), $report, new ImportLedger($report, $update), $dryRun, $update);

        // Two real runs at once would clean up each other's half-finished photos.
        if (! $dryRun && ! $this->lock()) {
            $this->error('Er loopt al een import. Wacht tot die klaar is en probeer het dan opnieuw.');

            return self::FAILURE;
        }
        try {
            $this->info($dryRun ? 'Droogloop: er wordt niets opgeslagen.' : 'Import gestart.');
            (new WordPressImport($context))->run();
        } finally {
            if (! $dryRun) {
                DB::select('SELECT pg_advisory_unlock(hashtext(?))', [self::LOCK]);
            }
            if (! $keepsCache) {
                File::deleteDirectory($cache);
            }
        }
        $this->printReport($report);
        $failures = $report->failures();
        if ($failures !== []) {
            $this->error('De import is niet volledig: '.implode('; ', $failures).'. Draai hem opnieuw; wat er al staat blijft goed.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** A lock of the database session: a run that is killed loses its connection and with it the lock. */
    private function lock(): bool
    {
        $row = DB::selectOne('SELECT pg_try_advisory_lock(hashtext(?)) AS locked', [self::LOCK]);

        return is_object($row) && ($row->locked ?? false) === true;
    }

    private function printReport(ImportReport $report): void
    {
        $outcomes = ['op de site', ...array_map(fn (ImportOutcome $outcome): string => $outcome->value, ImportOutcome::cases()), 'overgeslagen', 'mislukt'];
        $rows = [];
        foreach ($report->counts() as $kind => $counts) {
            $rows[] = [$kind, ...array_map(fn (string $outcome): int => $counts[$outcome] ?? 0, $outcomes)];
        }
        $this->table(['Soort', ...$outcomes], $rows);
        $warnings = $report->warnings();
        if ($warnings !== []) {
            $this->warn(count($warnings).' waarschuwing(en):');
            foreach (array_slice($warnings, 0, self::MAX_WARNINGS) as $warning) {
                $this->line("  - {$warning}");
            }
            if (count($warnings) > self::MAX_WARNINGS) {
                $this->line('  ... en nog '.(count($warnings) - self::MAX_WARNINGS).'.');
            }
        }
    }
}
