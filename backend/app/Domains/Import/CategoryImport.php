<?php

namespace App\Domains\Import;

use App\Domains\Trips\CategoryKind;
use App\Domains\Trips\TripCategory;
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
<<<<<<< HEAD
        $existing = $this->context->find(TripCategory::query(), 'legacy_term', $category['legacy_id'], 'slug', $this->aliases[$slug] ?? $slug);
=======
        $existing = $category['legacy_id'] === null ? null : TripCategory::query()->where('legacy_term', $category['legacy_id'])->first();
        $existing ??= TripCategory::query()->where('slug', $this->aliases[$slug] ?? $slug)->first();
>>>>>>> d6fc1b6affce09f6c19dc143b39ccfb89eeb04af
        $outcome = $this->context->outcome($existing, $existing?->getAttribute('legacy_term') !== null);
        $this->context->report->count(self::KIND, $outcome);
        if ($outcome === 'bestaat al') {
            return $existing?->id;
        }
        // Photos and HTML first (also in a dry run, so it counts the photos); the row is written in one go.
        $values = [
            'intro' => mb_substr($category['intro'], 0, 2000),
            'body_html' => $this->context->html->clean($category['body_html']),
            'legacy_term' => $category['legacy_id'],
            'image_media_id' => $this->context->photos->id($category['header_image']) ?? $existing?->image_media_id,
        ];
        if ($this->context->dryRun) {
            return $existing === null ? 'droogloop:'.$slug : $existing->id;
        }

        return DB::transaction(function () use ($category, $kind, $existing, $slug, $values): string {
<<<<<<< HEAD
            $row = $existing ?? new TripCategory(['slug' => $this->context->freeSlug(TripCategory::query(), 'slug', $slug, '/reis-categorie/'.$category['slug'].'/'), 'name' => mb_substr($category['name'], 0, 120), 'kind' => $kind]);
            $row->forceFill($values)->save();
            $this->context->moved('/reis-categorie/'.$category['slug'].'/', '/reis-categorie/'.$row->slug.'/');
=======
            $row = $existing ?? new TripCategory(['slug' => $slug, 'name' => mb_substr($category['name'], 0, 120), 'kind' => $kind]);
            $row->forceFill($values)->save();
>>>>>>> d6fc1b6affce09f6c19dc143b39ccfb89eeb04af

            return $row->id;
        });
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
