<?php

namespace App\Domains\Import;

use App\Domains\Redirects\RedirectRegistry;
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
        public readonly ImportLedger $ledger,
        public readonly bool $dryRun,
        public readonly bool $update,
    ) {}

    /**
     * The simple rule for content without a record per item (homepage): "nieuw" (no row yet), "bijwerken" (a row that
     * was never linked to the old site, or --update) or "bestaat al". Everything else goes through ImportLedger.
     */
    public function outcome(?Model $existing, bool $linked): string
    {
        if ($existing === null) {
            return 'nieuw';
        }

        return $this->update || ! $linked ? 'bijwerken' : 'bestaat al';
    }

    /**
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
     * A photo for an existing row: null when the old site has none, the library id when it was taken over, and the
     * photo the row already has when this one could not be taken over now.
     */
    public function photo(?string $url, ?string $current): ?string
    {
        return $url === null ? null : ($this->photos->id($url) ?? $current);
    }

    /**
     * Reads every address with the parser; a page that fails is reported, counted as "mislukt" and skipped.
     *
     * @template T
     *
     * @param  string  $kind  kind in the report
     * @param  list<string>  $urls
     * @param  callable(string, string): T  $parser
     * @return list<array{url: string, item: T}>
     */
    public function readAll(string $kind, array $urls, callable $parser): array
    {
        $items = [];
        foreach ($urls as $url) {
            try {
                $items[] = ['url' => $url, 'item' => $parser($this->site->page($url), $url)];
            } catch (Throwable $failure) {
                $this->failed($kind, $url, $failure->getMessage());
            }
        }

        return $items;
    }

    /** Counts and reports a page of the old site that could not be read. */
    public function failed(string $kind, string $url, string $reason): void
    {
        $this->report->count($kind, 'mislukt');
        $this->report->warn("{$url}: {$reason}");
    }
}
