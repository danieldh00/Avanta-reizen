<?php

namespace App\Domains\PublicSite;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/public (open, limit "public"): the travel offer for the public site. Answers are cached for a minute; only
 * published content, never personal data.
 */
class PublicTripsController
{
    private const SLUG = 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/';

    /** PostgreSQL knows no year 0; a date outside this century is a typo or a probe. */
    private const DATE = ['date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'];

    private const KINDS = ['type', 'bestemming', 'overig'];

    public function __construct(private readonly PublicTrips $trips, private readonly PublicCache $cache) {}

    /**
     * GET /api/public/reizen?bestemming=&type=&vertrek=&voor=&zoek=&beschikbaar=&nieuw_eerst=&limiet=: upcoming trips.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'bestemming' => ['sometimes', 'string', 'max:120', self::SLUG],
            'type' => ['sometimes', 'string', 'max:120', self::SLUG],
            'vertrek' => ['sometimes', ...self::DATE],
            'voor' => ['sometimes', ...self::DATE],
            'zoek' => ['sometimes', 'nullable', 'string', 'max:100'],
            'beschikbaar' => ['sometimes', 'boolean'],
            'nieuw_eerst' => ['sometimes', 'boolean'],
            'limiet' => ['sometimes', 'integer', 'min:1', 'max:'.PublicTrips::MAX_CARDS],
        ]);
        $filter = array_filter([
            'destination' => $request->filled('bestemming') ? $request->string('bestemming')->value() : null,
            'type' => $request->filled('type') ? $request->string('type')->value() : null,
            'departure' => $request->filled('vertrek') ? $request->string('vertrek')->value() : null,
            'before' => $request->filled('voor') ? $request->string('voor')->value() : null,
            'search' => trim($request->string('zoek')->value()) ?: null,
            'available' => $request->boolean('beschikbaar') ?: null,
            'new_first' => $request->boolean('nieuw_eerst') ?: null,
            'limit' => $request->filled('limiet') ? $request->integer('limiet') : null,
        ], fn (mixed $value): bool => $value !== null);

        // Free values (a search, any end date, any limit) are not cached and an empty answer is not either: the number of
        // cache items must follow the real offer, not what a visitor types.
        if (isset($filter['search']) || isset($filter['before']) || isset($filter['limit'])) {
            return response()->json(['items' => $this->trips->cards($filter)]);
        }

        return response()->json(['items' => $this->cache->rememberFound('trips', $filter, fn (): array => $this->trips->cards($filter))]);
    }

    /**
     * GET /api/public/reizen/kenmerken: the departure dates and the number of new trips (for the search bar).
     */
    public function facets(): JsonResponse
    {
        return response()->json($this->cache->remember('trip-facets', [], fn (): array => [
            'departure_dates' => $this->trips->departureDates(),
            'new_count' => $this->trips->newCount(),
        ]));
    }

    /**
     * GET /api/public/reizen/{slug}: one published trip; 404 when it is not online.
     */
    public function show(string $slug): JsonResponse
    {
        $trip = $this->cache->rememberFound('trip', ['slug' => $slug], fn (): ?array => $this->trips->trip($slug));

        return $trip === null ? self::notFound() : response()->json($trip);
    }

    /**
     * GET /api/public/reizen/oud/{legacyId}: the address of a trip by its WordPress id (old booking links).
     */
    public function legacy(int $legacyId): JsonResponse
    {
        $slug = $this->trips->slugByLegacyId($legacyId);

        return $slug === null ? self::notFound() : response()->json(['slug' => $slug]);
    }

    /**
     * GET /api/public/reistypes?soort=type|bestemming|overig: the categories of one kind with their trip count.
     */
    public function categories(Request $request): JsonResponse
    {
        $request->validate(['soort' => ['required', 'in:'.implode(',', self::KINDS)]]);
        $kind = $request->string('soort')->value();

        return response()->json(['items' => $this->cache->remember('categories', ['kind' => $kind], fn (): array => $this->trips->categories($kind))]);
    }

    public function category(string $slug): JsonResponse
    {
        $category = $this->cache->rememberFound('category', ['slug' => $slug], fn (): ?array => $this->trips->category($slug));

        return $category === null ? self::notFound() : response()->json($category);
    }

    /**
     * GET /api/public/reisleiders: the guides that are online.
     */
    public function guides(): JsonResponse
    {
        return response()->json(['items' => $this->cache->remember('guides', [], fn (): array => $this->trips->guides())]);
    }

    /**
     * GET /api/public/reisleiders/{reference}: one guide by address or WordPress id, with upcoming trips.
     */
    public function guide(string $reference): JsonResponse
    {
        $guide = $this->cache->rememberFound('guide', ['reference' => $reference], fn (): ?array => $this->trips->guide($reference));

        return $guide === null ? self::notFound() : response()->json($guide);
    }

    private static function notFound(): JsonResponse
    {
        return response()->json(['message' => 'Niet gevonden.'], 404);
    }
}
