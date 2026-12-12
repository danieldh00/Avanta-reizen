<?php

namespace App\Domains\Trips;

/**
 * Writes the gallery of a trip (table trip_gallery) in the given order.
 */
final class TripGallery
{
    /**
     * Replaces the gallery of the trip with these library ids, in this order.
     *
     * @param  list<string>  $mediaIds
     */
    public static function replace(string $tripId, array $mediaIds): void
    {
        TripGalleryItem::query()->where('trip_id', $tripId)->delete();
        if ($mediaIds === []) {
            return;
        }
        TripGalleryItem::query()->insert(array_map(
            fn (string $id, int $position): array => ['trip_id' => $tripId, 'media_id' => $id, 'position' => $position],
            $mediaIds, array_keys($mediaIds)));
    }
}
