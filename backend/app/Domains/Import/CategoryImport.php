<?php

namespace App\Domains\Import;

use App\Domains\Audit\AuditEntry;
use App\Domains\Trips\CategoryKind;
use App\Domains\Trips\TripCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Trip types and countries (reis-categorie) from the old site. A destination is matched to the seeded country by its
 * old id, its slug or an alias from database/reference/countries-0008.php, so no country appears twice. Leftover
 * categories that no trip uses (placeholders, lower-case labels, doubles of a used name) are skipped.
 */
final class CategoryImport
{
    private const KIND = 'reistype of land';

    private const PLACEHOLDERS = ['bestemming', 'type', 'nan', 'null', 'undefined', 'geen', 'overig'];

    /** @var array<string, string> country slug per alias */
    private array $aliases = [];

    public function __construct(private readonly ImportContext $context)
    {
        /** @var array<string, array{0: string, 1: string, 2: list<string>}> $countries */
        $countries = require database_path('reference/countries-0008.php');
        foreach ($countries as [, $slug, $aliases]) {
            foreach ($aliases as $alias) {
                $this->aliases[$alias] = $slug;
            }
        }
    }

    /**
     * Imports the categories and answers the new id per old slug (also for categories that already existed).
     *
     * @param  list<array{legacy_id: int|null, slug: string, name: string, intro: string, body_html: string, header_image: string|null, teasers: list<array{slug: string, is_new: bool, image: string|null}>}>  $categories
     * @param  array<string, true>  $typeSlugs  slugs used as trip type by some trip
     * @param  array<string, true>  $destinationSlugs  slugs used as destination by some trip
     * @return array<string, string>
     */
    public function run(array $categories, array $typeSlugs, array $destinationSlugs): array
    {
        $ids = [];
        $usedNames = [];
        foreach ($categories as $category) {
            if (isset($typeSlugs[$category['slug']]) || isset($destinationSlugs[$category['slug']])) {
                $usedNames[self::nameKey($category['name'])] = true;
            }
        }
        foreach ($categories as $category) {
            $kind = isset($typeSlugs[$category['slug']]) ? CategoryKind::Type
                : (isset($destinationSlugs[$category['slug']]) ? CategoryKind::Destination : CategoryKind::Other);
            if ($kind === CategoryKind::Other && self::leftover($category['name'], $usedNames)) {
                $this->context->report->count(self::KIND, 'overgeslagen');

                continue;
            }
            $id = $this->store($category, $kind);
            if ($id !== null) {
                $ids[$category['slug']] = $id;
            }
        }

        // A trip keeps its country or type when that page could not be read this time.
        foreach (array_keys($typeSlugs + $destinationSlugs) as $slug) {
            $known = isset($ids[$slug]) ? null
                : (TripCategory::query()->where('slug', $this->aliases[$slug] ?? $slug)->value('id') ?? $this->mergedInto(null, $slug));
            if (is_string($known)) {
                $ids[$slug] = $known;
            }
        }

        return $ids;
    }

    /**
     * @param  array{legacy_id: int|null, slug: string, name: string, intro: string, body_html: string, header_image: string|null}  $category
     */
    private function store(array $category, CategoryKind $kind): ?string
    {
        $slug = ImportText::slug($category['slug']);
        if ($slug === '' || $category['name'] === '') {
            $this->context->report->count(self::KIND, 'overgeslagen');
            $this->context->report->warn("Reistype of land zonder naam of slug: {$category['slug']}");

            return null;
        }
        $existing = $this->context->find(TripCategory::query(), 'legacy_term', $category['legacy_id'], 'slug', $this->aliases[$slug] ?? $slug);
        // The trips on the page change with every departure and are no part of the category itself.
        $source = new ImportSource(self::KIND, (string) ($category['legacy_id'] ?? $slug), "Reistype of land {$category['slug']}",
            array_diff_key($category, ['teasers' => true]));
        $merged = $existing === null ? $this->mergedInto($this->context->ledger->recordId($source), $slug) : null;
        if ($merged !== null) {
            $this->context->report->count(self::KIND, ImportOutcome::Deleted->value);

            return $merged;
        }
        $outcome = $this->context->ledger->decide($source, $existing, $existing?->getAttribute('legacy_term') !== null);
        if (! $outcome->writes()) {
            if ($existing !== null && ! $this->context->dryRun && $outcome !== ImportOutcome::Unchanged) {
                if ($outcome === ImportOutcome::Linked) {
                    $existing->forceFill(['legacy_term' => $category['legacy_id']])->save();
                }
                $this->context->ledger->kept($source, $existing->id);
            }

            return $existing?->id;
        }
        $missingBefore = $this->context->photos->missing();
        // Photos and HTML first (also in a dry run, so it counts the photos); the row is written in one go.
        $values = [
            'intro' => mb_substr($category['intro'], 0, 2000),
            'body_html' => $this->context->html->clean($category['body_html'], $source->name),
            'legacy_term' => $category['legacy_id'],
            'image_media_id' => $this->context->photos->id($category['header_image']) ?? $existing?->image_media_id,
        ];
        if ($this->context->dryRun) {
            return $existing === null ? 'droogloop:'.$slug : $existing->id;
        }

        $complete = $this->context->photos->missing() === $missingBefore;

        return DB::transaction(function () use ($category, $kind, $existing, $slug, $values, $source, $complete): ?string {
            if (! $this->context->ledger->confirm($source, $existing)) {
                return $existing !== null && TripCategory::query()->whereKey($existing->id)->exists() ? $existing->id : $this->mergedInto($existing?->id, $slug);
            }
            $row = $existing ?? new TripCategory(['slug' => $this->context->freeSlug(TripCategory::query(), 'slug', $slug, '/reis-categorie/'.$category['slug'].'/'), 'name' => mb_substr($category['name'], 0, 120), 'kind' => $kind]);
            $row->forceFill($values)->save();
            $this->context->moved('/reis-categorie/'.$category['slug'].'/', '/reis-categorie/'.$row->slug.'/');
            $this->context->ledger->written($source, $row->id, $complete);

            return $row->id;
        });
    }

    /**
     * The category a deleted one was merged into in the CRM (followed to the last one, which still exists), so its
     * trips keep a type or country; else null.
     *
     * @param  string|null  $id  id of the deleted row; null when no earlier run recorded it
     */
    private function mergedInto(?string $id, string $slug): ?string
    {
        $slugs = array_values(array_unique([$slug, $this->aliases[$slug] ?? $slug]));
        $seen = [];
        do {
            $merge = AuditEntry::query()->where('action', 'trip_category.merged')
                ->where(function (Builder $query) use ($id, $slugs): void {
                    // Entries without source_id are from before it was recorded.
                    $query->where('metadata->source_id', $id ?? '')
                        ->when($slugs !== [], fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query
                            ->whereIn('metadata->source', $slugs)
                            ->when($id !== null, fn (Builder $query) => $query->whereNull('metadata->source_id'))));
                })
                ->latest('occurred_at')->first(['subject_id']);
            $id = $merge?->subject_id;
            if ($id === null || isset($seen[$id])) {
                return null;
            }
            $seen[$id] = true;
            $slugs = [];
        } while (! TripCategory::query()->whereKey($id)->exists());

        return $id;
    }

    /**
     * A placeholder, a name without capitals or the double of a name in use.
     *
     * @param  array<string, true>  $usedNames
     */
    private static function leftover(string $name, array $usedNames): bool
    {
        $key = self::nameKey($name);
        $withoutCapital = preg_match('/\p{L}/u', $name) === 1 && $name === mb_strtolower($name);

        return $key === '' || in_array($key, self::PLACEHOLDERS, true) || $withoutCapital || isset($usedNames[$key]);
    }

    /** Lower case without accents, hyphens or double spaces ("saudi arabie" for "Saudi-Arabië"). */
    private static function nameKey(string $name): string
    {
        $ascii = (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);

        return trim((string) preg_replace('/\s+/', ' ', str_replace('-', ' ', strtolower($ascii))));
    }
}
