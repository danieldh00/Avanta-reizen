<?php

namespace App\Domains\Trips;

use App\Domains\Bookings\BookingDirectory;
use App\Domains\Guides\GuideDirectory;
use App\Domains\Media\MediaCatalog;

/**
 * The JSON shape of a trip: explicitly chosen fields only. The guide name, the photos and the number
 * of bookings come from the overview services of their domains, one query per kind for a whole list. `full` means
 * marked as fully booked or no places left.
 */
final class TripPresenter
{
    public function __construct(private readonly GuideDirectory $guides, private readonly MediaCatalog $media, private readonly BookingDirectory $bookings) {}

    /**
     * @param  iterable<Trip>  $trips
     * @return list<array<string, mixed>>
     */
    public function summaries(iterable $trips): array
    {
        $trips = is_array($trips) ? $trips : iterator_to_array($trips, false);
        $names = $this->guides->namesFor(array_values(array_filter(array_map(fn (Trip $trip): ?string => $trip->guide_id, $trips), is_string(...))));

        $booked = $this->bookings->activeCounts(array_values(array_map(fn (Trip $trip): string => $trip->id, $trips)));

        return array_values(array_map(fn (Trip $trip): array => self::summary($trip, $names, $booked[$trip->id] ?? 0), $trips));
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Trip $trip): array
    {
        $galleryIds = $trip->galleryIds();
        $tiles = $this->media->tiles(array_values(array_filter([$trip->hero_media_id, $trip->card_media_id, ...$galleryIds], is_string(...))));
        $names = $this->guides->namesFor($trip->guide_id === null ? [] : [$trip->guide_id]);
        $categories = $trip->categories()->orderBy('kind')->orderBy('name')->get(['trip_categories.id', 'trip_categories.name', 'trip_categories.kind']);

        $booked = $this->bookings->activeCounts([$trip->id])[$trip->id] ?? 0;

        return self::summary($trip, $names, $booked) + [
            'tagline' => $trip->tagline,
            'summary' => $trip->summary,
            'body_html' => $trip->body_html,
            'duration_label' => $trip->duration_label,
            'duration_days' => $trip->duration_days,
            'old_price_cents' => $trip->old_price_cents,
            'offer_until' => $trip->offer_until?->format('Y-m-d'),
            'extra_costs_cents' => $trip->extra_costs_cents,
            'deposit_cents' => $trip->deposit_cents,
            'price_note' => $trip->price_note,
            'status_label' => $trip->status_label,
            'guaranteed' => $trip->guaranteed,
            'is_new' => $trip->is_new,
            'categories' => $categories->map(fn (TripCategory $category): array => [
                'id' => $category->id, 'name' => $category->name, 'kind' => $category->kind->value,
            ])->values()->all(),
            'hero' => $trip->hero_media_id === null ? null : ($tiles[$trip->hero_media_id] ?? null),
            'card' => $trip->card_media_id === null ? null : ($tiles[$trip->card_media_id] ?? null),
            'gallery_title' => $trip->gallery_title,
            'gallery_subtitle' => $trip->gallery_subtitle,
            'gallery' => array_values(array_filter(array_map(fn (string $id): ?array => $tiles[$id] ?? null, $galleryIds))),
            'updated_at' => $trip->updated_at->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, string>  $guideNames
     * @return array<string, mixed>
     */
    private static function summary(Trip $trip, array $guideNames, int $booked): array
    {
        return [
            'id' => $trip->id,
            'slug' => $trip->slug,
            'title' => $trip->title,
            'trip_code' => $trip->trip_code,
            'departure_date' => $trip->departure_date->format('Y-m-d'),
            'price_cents' => $trip->price_cents,
            'capacity' => $trip->capacity,
            'booked' => $booked,
            'fully_booked' => $trip->fully_booked,
            'full' => $trip->fully_booked || ($trip->capacity !== null && $booked >= $trip->capacity),
            'published' => $trip->published,
            'guide' => $trip->guide_id === null ? null : ['id' => $trip->guide_id, 'name' => $guideNames[$trip->guide_id] ?? ''],
        ];
    }
}
