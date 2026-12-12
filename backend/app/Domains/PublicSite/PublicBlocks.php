<?php

namespace App\Domains\PublicSite;

use App\Domains\Media\MediaCatalog;
use App\Domains\Pages\Blocks\BlockValidator;

/**
 * The blocks of a page or post for the public site: the blocks as stored, with next to them the photos they use
 * (alt text and a URL per width, keyed by photo id). A photo that is gone or not ready is left out of the map, so the
 * site shows no broken image.
 */
final class PublicBlocks
{
    public function __construct(private readonly MediaCatalog $media) {}

    /**
     * @param  list<array<mixed>>  $blocks
     * @param  string|null  $headerPhotoId  the photo of the page or post itself
     * @return array{blocks: list<array<mixed>>, image: array<string, mixed>|null, photos: array<string, array<string, mixed>>}
     */
    public function present(array $blocks, ?string $headerPhotoId): array
    {
        $ids = BlockValidator::mediaIds($blocks);
        if ($headerPhotoId !== null) {
            $ids[] = $headerPhotoId;
        }
        $photos = $this->media->publicImages(array_values(array_unique($ids)));

        return [
            'blocks' => $blocks,
            'image' => $headerPhotoId === null ? null : ($photos[$headerPhotoId] ?? null),
            // An array, not an object: the answer goes through the cache, which does not restore objects (cache.serializable_classes).
            'photos' => $photos,
        ];
    }
}
