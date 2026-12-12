<?php

namespace App\Domains\Media;

/**
 * Read-only access to library photos for other domains (guides, trips, CMS): they store a photo id and use this
 * service to check it and to show it, never the Media model.
 */
final class MediaCatalog
{
    /**
     * Locks the given photos FOR SHARE (inside the caller's transaction) and tells whether all of them exist and are
     * processed. The lock keeps a photo from being deleted between this check and the caller's save.
     *
     * @param  list<string>  $ids
     */
    public function lockReady(array $ids): bool
    {
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return true;
        }
        $ready = Media::query()->whereKey($ids)->where('status', MediaStatus::Ready->value)->sharedLock()->pluck('id');

        return $ready->count() === count($ids);
    }

    /**
     * Locks the given photos FOR SHARE and answers the ids among them that exist and are ready, in the given order.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function lockReadyIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $ready = [];
        foreach (Media::query()->whereKey(array_values(array_unique($ids)))->where('status', MediaStatus::Ready->value)->sharedLock()->pluck('id') as $id) {
            if (is_string($id)) {
                $ready[$id] = true;
            }
        }

        return array_values(array_filter($ids, fn (string $id): bool => isset($ready[$id])));
    }

    /**
     * Small descriptions of the given photos for a screen, keyed by id; a missing photo is left out.
     *
     * @param  list<string>  $ids
     * @return array<string, array{id: string, title: string, alt_text: string, thumbnail_url: string|null}>
     */
    public function tiles(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $tiles = [];
        foreach (Media::query()->whereKey(array_values(array_unique($ids)))->get(['id', 'title', 'alt_text', 'variants']) as $photo) {
            $urls = $photo->variantUrls();
            $tiles[$photo->id] = [
                'id' => $photo->id,
                'title' => $photo->title,
                'alt_text' => $photo->alt_text,
                'thumbnail_url' => $urls === [] ? null : reset($urls),
            ];
        }

        return $tiles;
    }

    /**
     * The photos for the public site, keyed by id: alt text, caption, size and the URL per width (for srcset). Only
     * processed photos; a missing or unfinished photo is left out, so the site shows no broken image.
     *
     * @param  list<string>  $ids
     * @return array<string, array{alt: string, caption: string, width: int|null, height: int|null, variants: array<int, string>}>
     */
    public function publicImages(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn (string $id): bool => $id !== '')));
        if ($ids === []) {
            return [];
        }
        $images = [];
        foreach (Media::query()->whereKey($ids)->where('status', MediaStatus::Ready->value)
            ->get(['id', 'alt_text', 'caption', 'width', 'height', 'variants']) as $photo) {
            $images[$photo->id] = ['alt' => $photo->alt_text, 'caption' => $photo->caption, 'width' => $photo->width,
                'height' => $photo->height, 'variants' => $photo->variantUrls()];
        }

        return $images;
    }
}
