<?php

namespace App\Domains\PublicSite;

use App\Domains\Media\MediaCatalog;

/**
 * Collects the photo ids of a set of rows and swaps them for the public description of the photo (alt text and a
 * URL per width), in one query for the whole set.
 */
final class PublicImages
{
    public function __construct(private readonly MediaCatalog $media) {}

    /**
     * Replaces every `<field>` that holds a photo id by the photo (or null when it is gone or not ready).
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $fields
     * @return list<array<string, mixed>>
     */
    public function attach(array $rows, array $fields): array
    {
        $ids = [];
        foreach ($rows as $row) {
            foreach ($fields as $field) {
                if (is_string($row[$field] ?? null)) {
                    $ids[] = $row[$field];
                }
            }
        }
        $images = $this->media->publicImages($ids);
        foreach ($rows as $index => $row) {
            foreach ($fields as $field) {
                $id = $row[$field] ?? null;
                $rows[$index][$field] = is_string($id) ? ($images[$id] ?? null) : null;
            }
        }

        return $rows;
    }

    /**
     * The photos of a list of ids, in that order; missing or unfinished photos are left out.
     *
     * @param  list<string>  $ids
     * @return list<array{alt: string, caption: string, width: int|null, height: int|null, variants: array<int, string>}>
     */
    public function list(array $ids): array
    {
        $images = $this->media->publicImages($ids);

        return array_values(array_filter(array_map(fn (string $id): ?array => $images[$id] ?? null, $ids)));
    }
}
