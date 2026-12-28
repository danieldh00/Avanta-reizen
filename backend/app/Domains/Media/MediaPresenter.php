<?php

namespace App\Domains\Media;

/**
 * The JSON shape of a photo: explicitly chosen fields only (no uploader, no legacy URL).
 */
final class MediaPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(Media $media): array
    {
        $urls = $media->variantUrls();

        return [
            'id' => $media->id,
            'status' => $media->status->value,
            'failure_reason' => $media->failure_reason,
            'title' => $media->title,
            'alt_text' => $media->alt_text,
            'width' => $media->width,
            'height' => $media->height,
            'thumbnail_url' => $urls === [] ? null : reset($urls),
            'created_at' => $media->created_at->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(Media $media): array
    {
        return self::summary($media) + [
            'source' => $media->source->value,
            'caption' => $media->caption,
            'photographer' => $media->photographer,
            'bytes' => $media->bytes,
            'variants' => array_map(
                fn (int $width, string $url): array => ['width' => $width, 'url' => $url],
                array_keys($media->variantUrls()),
                array_values($media->variantUrls()),
            ),
            'countries' => $media->countries()->orderBy('name')->get(['trip_categories.id', 'trip_categories.name'])
                ->map(fn ($country): array => ['id' => $country->id, 'name' => $country->name])->all(),
            'updated_at' => $media->updated_at->toIso8601String(),
        ];
    }
}
