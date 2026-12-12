<?php

namespace App\Domains\Import;

<<<<<<< HEAD
use App\Domains\Redirects\RedirectRegistry;
=======
>>>>>>> d6fc1b6affce09f6c19dc143b39ccfb89eeb04af
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * What every part of one import run shares: the site, the photo importer, the HTML cleaner, the report and the two
 * switches (dry run: write nothing; update: overwrite rows that were imported before).
 */
final class ImportContext
{
    public function __construct(
        public readonly WordPressSite $site,
        public readonly PhotoImporter $photos,
        public readonly ImportedHtml $html,
        public readonly ImportReport $report,
        public readonly bool $dryRun,
        public readonly bool $update,
    ) {}

    /**
     * Decides what happens to one record: "nieuw" (no row yet), "bijwerken" (a row that was never linked to the old
     * site, such as a seeded country, or --update) or "bestaat al" (left alone, so changes made in the CRM stay).
     */
    public function outcome(?Model $existing, bool $linked): string
    {
        if ($existing === null) {
            return 'nieuw';
        }

        return $this->update || ! $linked ? 'bijwerken' : 'bestaat al';
    }

    /**
<<<<<<< HEAD
     * Notes that an old address now leads to a new one (a 301), when they differ (slug cleaned, doubled or renamed).
     * Nothing is written in a dry run.
     */
    public function moved(string $oldPath, string $newPath): void
    {
        $oldPath = ImportText::path($oldPath);
        if ($oldPath === $newPath || $this->dryRun) {
            return;
        }
        app(RedirectRegistry::class)->recordMove($oldPath, $newPath, 'WordPress-import', null);
        $this->report->count('doorverwijzing', 'nieuw');
    }

    /**
=======
>>>>>>> d6fc1b6affce09f6c19dc143b39ccfb89eeb04af
     * The row for an old record: by its old WordPress id, else by slug when that row is not linked to another old
     * record (two old addresses can give the same slug, e.g. "±11-dagen-x" and "11-dagen-x").
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return TModel|null
     */
    public function find(Builder $query, string $legacyColumn, ?int $legacyId, string $slugColumn, string $slug): ?Model
    {
        if ($legacyId !== null) {
            $byId = (clone $query)->where($legacyColumn, $legacyId)->first();
            if ($byId !== null) {
                return $byId;
            }
        }

        return (clone $query)->where($slugColumn, $slug)->whereNull($legacyColumn)->first();
    }

    /**
     * A slug that is still free: the slug itself, else with -2, -3, ... (the old address is noted in the report).
     *
     * @param  Builder<covariant Model>  $query
     */
    public function freeSlug(Builder $query, string $slugColumn, string $slug, string $oldPath): string
    {
        $candidate = $slug;
        for ($suffix = 2; (clone $query)->where($slugColumn, $candidate)->exists(); $suffix++) {
            $candidate = $slug.'-'.$suffix;
        }
        if ($candidate !== $slug) {
            $this->report->warn("{$oldPath} krijgt de slug {$candidate} (de slug {$slug} is al bezet).");
        }

        return $candidate;
    }

    /**
     * Reads every address with the parser; a page that fails is reported and skipped.
     *
     * @template T
     *
     * @param  list<string>  $urls
     * @param  callable(string, string): T  $parser
     * @return list<array{url: string, item: T}>
     */
    public function readAll(array $urls, callable $parser): array
    {
        $items = [];
        foreach ($urls as $url) {
            try {
                $items[] = ['url' => $url, 'item' => $parser($this->site->page($url), $url)];
            } catch (Throwable $failure) {
                $this->report->warn("{$url}: {$failure->getMessage()}");
            }
        }

        return $items;
    }
}
