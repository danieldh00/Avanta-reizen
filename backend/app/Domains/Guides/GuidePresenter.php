<?php

namespace App\Domains\Guides;

use App\Domains\Media\MediaCatalog;

/**
 * The JSON shape of a guide: explicitly chosen fields only. Photos are shown as small tiles from MediaCatalog.
 */
final class GuidePresenter
{
    public function __construct(private readonly MediaCatalog $media) {}

    /**
     * The rows of the list; the portraits of all rows are read in one query.
     *
     * @param  iterable<Guide>  $guides
     * @return list<array<string, mixed>>
     */
    public function summaries(iterable $guides): array
    {
        $guides = is_array($guides) ? $guides : iterator_to_array($guides, false);
        $portraits = $this->media->tiles(array_values(array_filter(
            array_map(fn (Guide $guide): ?string => $guide->portrait_media_id, $guides), is_string(...))));

        return array_values(array_map(fn (Guide $guide): array => self::summary($guide, $portraits), $guides));
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Guide $guide): array
    {
        $galleryIds = $guide->galleryIds();
        $tiles = $this->media->tiles(array_values(array_filter(
            [$guide->portrait_media_id, $guide->header_media_id, ...$galleryIds], is_string(...))));

        return self::summary($guide, $tiles) + [
            'city' => $guide->city,
            'since' => $guide->since,
            'quote' => $guide->quote,
            'intro' => $guide->intro,
            'body_html' => $guide->body_html,
            'header' => $guide->header_media_id === null ? null : ($tiles[$guide->header_media_id] ?? null),
            'gallery_title' => $guide->gallery_title,
            'gallery_subtitle' => $guide->gallery_subtitle,
            'gallery' => array_values(array_filter(array_map(fn (string $id): ?array => $tiles[$id] ?? null, $galleryIds))),
            'updated_at' => $guide->updated_at->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, array{id: string, title: string, alt_text: string, thumbnail_url: string|null}>  $tiles
     * @return array<string, mixed>
     */
    private static function summary(Guide $guide, array $tiles): array
    {
        return [
            'id' => $guide->id,
            'slug' => $guide->slug,
            'name' => $guide->name,
            'surname' => $guide->surname,
            'published' => $guide->published,
            'sort_order' => $guide->sort_order,
            'portrait' => $guide->portrait_media_id === null ? null : ($tiles[$guide->portrait_media_id] ?? null),
        ];
    }
}
