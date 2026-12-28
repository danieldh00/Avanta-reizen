<?php

namespace App\Domains\Import;

use App\Domains\Trips\Trip;
use App\Domains\Trips\TripCategory;
use App\Domains\Trips\TripGallery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Trips (reizen) from the old site: facts, prices, text, guide, trip types and countries, header and card photo and
 * the gallery. A trip without a departure date is skipped (the new table demands one). A trip whose guide is not known
 * yet is online too ("reisleider volgt"); the coming ones are named in the report. Whether an existing trip is online
 * stays as the office left it.
 */
final class TripImport
{
    private const KIND = 'reis';

    private const MAX_GALLERY = 40;

    private const MAX_CENTS = 100_000_000;

    /** @var list<string> coming trips on the old site without a (known) guide */
    private array $withoutGuide = [];

    public function __construct(private readonly ImportContext $context) {}

    /**
     * @param  list<array<string, mixed>>  $trips  parsed trips (WordPressPages::trip)
     * @param  array<int|string, string>  $guideIds  new guide id per old slug or old post id
     * @param  array<string, string>  $categoryIds  new category id per old slug
     * @param  array<string, array{slug: string, is_new: bool, image: string|null}>  $teasers  teaser per trip slug
     * @param  bool  $categoriesRead  false when a category page could not be read: a trip then keeps the types,
     *                                countries, "nieuw" and card photo it has where the old site does not say
     */
    public function run(array $trips, array $guideIds, array $categoryIds, array $teasers, bool $categoriesRead = true): void
    {
        foreach ($trips as $trip) {
            /** @var array{legacy_id: int|null, slug: string, title: string, tagline: string, header_image: string|null, og_image: string|null, body_html: string, trip_code: string|null, departure_date: string|null, duration_label: string, duration_days: int|null, price_cents: int|null, old_price_cents: int|null, offer_until: string|null, extra_costs_cents: int|null, destinations: list<string>, types: list<string>, guide_slug: string|null, guaranteed: bool, fully_booked: bool, status_label: string, gallery: array{title: string, subtitle: string, images: list<array{url: string, alt: string}>}} $trip */
            $this->store($trip, $guideIds, $categoryIds, $teasers[$trip['slug']] ?? null, $categoriesRead);
        }
        if ($this->withoutGuide !== []) {
            $this->context->report->warn(count($this->withoutGuide).' komende reizen hebben nog geen reisleider; de site toont "reisleider volgt": '.implode(', ', $this->withoutGuide).'.', true);
        }
    }

    /**
     * @param  array{legacy_id: int|null, slug: string, title: string, tagline: string, header_image: string|null, og_image: string|null, body_html: string, trip_code: string|null, departure_date: string|null, duration_label: string, duration_days: int|null, price_cents: int|null, old_price_cents: int|null, offer_until: string|null, extra_costs_cents: int|null, destinations: list<string>, types: list<string>, guide_slug: string|null, guaranteed: bool, fully_booked: bool, status_label: string, gallery: array{title: string, subtitle: string, images: list<array{url: string, alt: string}>}}  $trip
     * @param  array<int|string, string>  $guideIds
     * @param  array<string, string>  $categoryIds
     * @param  array{slug: string, is_new: bool, image: string|null}|null  $teaser
     */
    private function store(array $trip, array $guideIds, array $categoryIds, ?array $teaser, bool $categoriesRead): void
    {
        $slug = ImportText::slug($trip['slug']);
        if ($slug === '' || $trip['title'] === '' || $trip['departure_date'] === null) {
            $this->context->report->count(self::KIND, 'overgeslagen');
            $this->context->report->warn("Reis zonder titel of vertrekdatum overgeslagen: {$trip['slug']}");

            return;
        }
        if ($trip['guide_slug'] !== null && ! isset($guideIds[$trip['guide_slug']])) {
            $this->context->report->warn("Reisleider van reis {$trip['slug']} niet gevonden ({$trip['guide_slug']}).", true);
        }
        $existing = $this->context->find(Trip::query(), 'legacy_post', $trip['legacy_id'], 'slug', $slug);
        $guideId = $trip['guide_slug'] === null ? null : ($guideIds[$trip['guide_slug']] ?? $existing?->guide_id);
        $wanted = [...$trip['destinations'], ...$trip['types']];
        $categories = array_values(array_unique(array_filter(array_map(fn (string $slug): ?string => $categoryIds[$slug] ?? null, $wanted))));
        // What the old site could not tell this time is not compared, and an existing trip keeps what it has.
        $teaserKnown = $teaser !== null || $categoriesRead;
        $categoriesKnown = $categoriesRead || array_diff($wanted, array_map(strval(...), array_keys($categoryIds))) === [];
        if (! $categoriesKnown && $existing !== null) {
            $categories = array_values(array_unique([...$categories, ...$existing->categories()->get()->map(fn (TripCategory $category): string => $category->id)->all()]));
        }
        $source = new ImportSource(self::KIND, (string) ($trip['legacy_id'] ?? $slug), "Reis {$trip['slug']}",
            [...$trip, 'guide_id' => $guideId, ...($teaserKnown ? ['teaser' => $teaser] : []), ...($categoriesKnown ? ['category_ids' => $categories] : [])]);
        $fromOlderRun = $existing !== null && $this->context->ledger->isUnknown($source);
        $outcome = $this->context->ledger->decide($source, $existing, $existing?->legacy_post !== null, adopt: false);
        if ($guideId === null && $outcome !== ImportOutcome::Deleted && $trip['departure_date'] >= CarbonImmutable::today()->toDateString()) {
            $this->withoutGuide[] = $trip['slug'];
        }
        if (! $outcome->writes()) {
            if ($existing !== null && ! $this->context->dryRun && $outcome !== ImportOutcome::Unchanged) {
                if ($outcome === ImportOutcome::Linked) {
                    $existing->forceFill(['legacy_post' => $trip['legacy_id']])->save();
                }
                $this->context->ledger->kept($source, $existing->id);
            }

            return;
        }
        $missingBefore = $this->context->photos->missing();
        // Photos and HTML first (also in a dry run, so it counts the photos); the rows are written in one go.
        $values = [
            'legacy_post' => $trip['legacy_id'],
            'slug' => $existing === null ? $this->context->freeSlug(Trip::query(), 'slug', $slug, '/reis/'.$trip['slug'].'/') : $existing->slug,
            'title' => mb_substr($trip['title'], 0, 200),
            'trip_code' => $trip['trip_code'] === null ? null : mb_substr($trip['trip_code'], 0, 40),
            'tagline' => mb_substr($trip['tagline'], 0, 300),
            'summary' => ImportText::summary($trip['body_html']),
            'body_html' => $this->context->html->clean($trip['body_html'], $source->name),
            'departure_date' => $trip['departure_date'],
            'duration_label' => mb_substr($trip['duration_label'], 0, 60),
            'duration_days' => $trip['duration_days'] !== null && $trip['duration_days'] >= 1 && $trip['duration_days'] <= 366 ? $trip['duration_days'] : null,
            'price_cents' => self::cents($trip['price_cents']),
            'old_price_cents' => self::cents($trip['old_price_cents']),
            'offer_until' => $trip['offer_until'],
            'extra_costs_cents' => self::cents($trip['extra_costs_cents']),
            'status_label' => $trip['status_label'],
            'guaranteed' => $trip['guaranteed'],
            'fully_booked' => $trip['fully_booked'],
            'is_new' => $teaserKnown || $existing === null ? $teaser['is_new'] ?? false : $existing->is_new,
            'guide_id' => $guideId,
            'hero_media_id' => $this->context->photo($trip['header_image'], $existing?->hero_media_id),
            'card_media_id' => ! $teaserKnown && $existing?->card_media_id !== null ? $existing->card_media_id : $this->context->photo($teaser['image'] ?? $trip['gallery']['images'][0]['url'] ?? $trip['og_image'], $existing?->card_media_id),
            'gallery_title' => mb_substr($trip['gallery']['title'], 0, 120),
            'gallery_subtitle' => mb_substr($trip['gallery']['subtitle'], 0, 200),
            // An earlier version of this import left a trip without a guide offline; nobody chose that, so it goes online.
            'published' => $existing === null || $existing->published
                || ($fromOlderRun && $outcome === ImportOutcome::Updated && $existing->guide_id === null && ! $this->context->update),
        ];
        $gallery = [];
        foreach (array_slice($trip['gallery']['images'], 0, self::MAX_GALLERY) as $image) {
            $id = $this->context->photos->id($image['url'], $image['alt']);
            if ($id !== null && ! in_array($id, $gallery, true)) {
                $gallery[] = $id;
            }
        }
        if ($this->context->dryRun) {
            return;
        }

        $complete = $teaserKnown && $categoriesKnown && $this->context->photos->missing() === $missingBefore;
        DB::transaction(function () use ($existing, $values, $categories, $gallery, $trip, $source, $complete): void {
            if (! $this->context->ledger->confirm($source, $existing)) {
                return;
            }
            $row = $existing ?? new Trip;
            $row->forceFill($values)->save();
            $this->context->moved('/reis/'.$trip['slug'].'/', '/reis/'.$row->slug.'/');
            $this->replaceCategories($row->id, $categories);
            TripGallery::replace($row->id, $gallery);
            $this->context->ledger->written($source, $row->id, $complete);
        });
    }

    /**
     * @param  list<string>  $categoryIds
     */
    private function replaceCategories(string $tripId, array $categoryIds): void
    {
        DB::table('trip_category_links')->where('trip_id', $tripId)->delete();
        DB::table('trip_category_links')->insert(array_map(fn (string $id): array => ['trip_id' => $tripId, 'category_id' => $id], $categoryIds));
    }

    private static function cents(?int $cents): ?int
    {
        return $cents !== null && $cents >= 0 && $cents <= self::MAX_CENTS ? $cents : null;
    }
}
