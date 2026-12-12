<?php

namespace App\Domains\Import;

use App\Domains\Guides\GalleryItem;
use App\Domains\Guides\Guide;
use Illuminate\Support\Facades\DB;

/**
 * Guides (reisleiders) from the old site with their profile, portrait, second photo and gallery, in the order of the
 * list on /reisleider/. A guide is found again by its old post id, else by its slug.
 */
final class GuideImport
{
    private const KIND = 'reisleider';

    private const MAX_GALLERY = 40;

    public function __construct(private readonly ImportContext $context) {}

    /**
     * Imports the guides and answers the new id per old slug and per old post id (a trip links by either).
     *
     * @param  list<array{legacy_id: int|null, slug: string, name: string, surname: string, city: string, since: string, quote: string, intro: string, body_html: string, portrait: string|null, image: string|null, gallery: array{title: string, subtitle: string, images: list<array{url: string, alt: string}>}}>  $guides
     * @param  list<string>  $order  slugs (or old ids) in the order of the list on the site
     * @return array<int|string, string>
     */
    public function run(array $guides, array $order): array
    {
        $position = array_flip($order);
        $ids = [];
        foreach ($guides as $guide) {
            $id = $this->store($guide, (int) ($position[$guide['slug']] ?? $position[(string) $guide['legacy_id']] ?? count($order)));
            if ($id !== null) {
                $ids[$guide['slug']] = $id;
                if ($guide['legacy_id'] !== null) {
                    $ids[(string) $guide['legacy_id']] = $id;
                }
            }
        }

        return $ids;
    }

    /**
     * @param  array{legacy_id: int|null, slug: string, name: string, surname: string, city: string, since: string, quote: string, intro: string, body_html: string, portrait: string|null, image: string|null, gallery: array{title: string, subtitle: string, images: list<array{url: string, alt: string}>}}  $guide
     */
    private function store(array $guide, int $sortOrder): ?string
    {
        $slug = ImportText::slug($guide['slug']);
        if ($slug === '' || $guide['name'] === '') {
            $this->context->report->count(self::KIND, 'overgeslagen');
            $this->context->report->warn("Reisleider zonder naam of slug: {$guide['slug']}");

            return null;
        }
<<<<<<< HEAD
        $existing = $this->context->find(Guide::query(), 'legacy_post', $guide['legacy_id'], 'slug', $slug);
=======
        $existing = $guide['legacy_id'] === null ? null : Guide::query()->where('legacy_post', $guide['legacy_id'])->first();
        $existing ??= Guide::query()->where('slug', $slug)->first();
>>>>>>> d6fc1b6affce09f6c19dc143b39ccfb89eeb04af
        $outcome = $this->context->outcome($existing, $existing?->legacy_post !== null);
        $this->context->report->count(self::KIND, $outcome);
        if ($outcome === 'bestaat al') {
            return $existing?->id;
        }
        // Photos and HTML first (also in a dry run, so it counts the photos); the rows are written in one go.
        $gallery = $this->gallery($guide['gallery']['images']);
        $values = [
            'legacy_post' => $guide['legacy_id'],
<<<<<<< HEAD
            'slug' => $existing === null ? $this->context->freeSlug(Guide::query(), 'slug', $slug, '/reisleider/'.$guide['slug'].'/') : $existing->slug,
=======
            'slug' => $existing === null ? $slug : $existing->slug,
>>>>>>> d6fc1b6affce09f6c19dc143b39ccfb89eeb04af
            'name' => mb_substr($guide['name'], 0, 120),
            'surname' => mb_substr($guide['surname'], 0, 80),
            'city' => mb_substr($guide['city'], 0, 80),
            'since' => $guide['since'],
            'quote' => mb_substr($guide['quote'], 0, 300),
            'intro' => mb_substr($guide['intro'], 0, 1000),
            'body_html' => $this->context->html->clean($guide['body_html']),
            'portrait_media_id' => $this->context->photos->id($guide['portrait']),
            'header_media_id' => $this->context->photos->id($guide['image']),
            'gallery_title' => mb_substr($guide['gallery']['title'], 0, 120),
            'gallery_subtitle' => mb_substr($guide['gallery']['subtitle'], 0, 200),
            'published' => $existing === null ? true : $existing->published,
            'sort_order' => $sortOrder,
        ];
        if ($this->context->dryRun) {
            return $existing === null ? 'droogloop:'.$slug : $existing->id;
        }

<<<<<<< HEAD
        return DB::transaction(function () use ($existing, $values, $gallery, $guide): string {
            $row = $existing ?? new Guide;
            $row->forceFill($values)->save();
            $this->context->moved('/reisleider/'.$guide['slug'].'/', '/reisleider/'.$row->slug.'/');
=======
        return DB::transaction(function () use ($existing, $values, $gallery): string {
            $row = $existing ?? new Guide;
            $row->forceFill($values)->save();
>>>>>>> d6fc1b6affce09f6c19dc143b39ccfb89eeb04af
            GalleryItem::query()->where('guide_id', $row->id)->delete();
            GalleryItem::query()->insert(array_map(
                fn (string $id, int $position): array => ['guide_id' => $row->id, 'media_id' => $id, 'position' => $position],
                $gallery, array_keys($gallery)));

            return $row->id;
        });
    }

    /**
     * The library ids of the gallery photos, in order, without doubles.
     *
     * @param  list<array{url: string, alt: string}>  $images
     * @return list<string>
     */
    private function gallery(array $images): array
    {
        $ids = [];
        foreach (array_slice($images, 0, self::MAX_GALLERY) as $image) {
            $id = $this->context->photos->id($image['url'], $image['alt']);
            if ($id !== null && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
