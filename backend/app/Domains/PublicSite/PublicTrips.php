<?php

namespace App\Domains\PublicSite;

use App\Domains\Bookings\BookingDirectory;
use App\Domains\Trips\CurrentPrice;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The travel offer as the public site shows it: only published trips that have not left yet ("today" in Amsterdam),
 * travel types and destinations with their number of trips, and guides that are online. Lists leave out the large
 * text columns. A read model on the tables of Trips and Guides; it never writes.
 */
final class PublicTrips
{
    /** Columns of a trip card (list, homepage, guide page). */
    private const CARD = ['t.slug', 't.title', 't.summary', 't.trip_code', 't.departure_date', 't.duration_label', 't.price_cents',
        't.old_price_cents', 't.offer_until', 't.extra_costs_cents', 't.status_label', 't.guaranteed', 't.is_new',
        't.card_media_id as image'];

    /** Most cards in one answer. */
    public const MAX_CARDS = 200;

    public function __construct(private readonly PublicImages $images) {}

    /**
     * Whether a trip is full: marked by office, or no seat left. The same rule as BookingWriter, so a visitor never fills
     * in the whole form for a trip that is full.
     *
     * @return literal-string
     */
    private static function fullSql(): string
    {
        return '(t.fully_booked OR (t.capacity IS NOT NULL AND '.BookingDirectory::seatsTakenSql('t.id').' >= t.capacity))';
    }

    /** Adds the columns of a trip card, with the computed `fully_booked`. */
    private static function selectCard(Builder $query): Builder
    {
        return $query->select(self::CARD)->addSelect('t.id')->selectRaw(self::fullSql().' AS fully_booked');
    }

    /**
     * Upcoming trips by departure, filtered.
     *
     * @param  array{destination?: string, type?: string, departure?: string, before?: string, search?: string, available?: bool, new_first?: bool, limit?: int}  $filter
     * @return list<array<string, mixed>>
     */
    public function cards(array $filter): array
    {
        $query = self::selectCard($this->upcoming());
        foreach (array_filter([$filter['destination'] ?? null, $filter['type'] ?? null]) as $asked) {
            $slug = self::currentCategorySlug($asked);
            $query->whereExists(fn (Builder $inner) => $inner->from('trip_category_links as l')->join('trip_categories as c', 'c.id', '=', 'l.category_id')
                ->whereColumn('l.trip_id', 't.id')->where('c.slug', $slug));
        }
        if (isset($filter['departure'])) {
            $query->where('t.departure_date', $filter['departure']);
        }
        if (isset($filter['before'])) {
            $query->where('t.departure_date', '<=', $filter['before']);
        }
        if (($filter['available'] ?? false) === true) {
            $query->whereRaw('NOT '.self::fullSql());
        }
        $search = $filter['search'] ?? '';
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $inner) => $inner->where('t.title', 'ilike', $pattern)->orWhere('t.trip_code', 'ilike', $pattern)
                ->orWhereExists(fn (Builder $country) => $country->from('trip_category_links as l')->join('trip_categories as c', 'c.id', '=', 'l.category_id')
                    ->whereColumn('l.trip_id', 't.id')->where('c.kind', 'bestemming')->where('c.name', 'ilike', $pattern)));
        }
        if (($filter['new_first'] ?? false) === true) {
            $query->orderByDesc('t.is_new');
        }
        $query->orderBy('t.departure_date')->orderBy('t.title')->orderBy('t.slug')->limit(min(self::MAX_CARDS, $filter['limit'] ?? self::MAX_CARDS));

        return $this->finishCards(self::rows($query->get()->all()));
    }

    /**
     * The address of a category today. A block on a page keeps the address it was made with: after a new address or a
     * merge the redirect tells which category it is now. An unknown address stays as it is (and finds no trips).
     */
    private static function currentCategorySlug(string $slug): string
    {
        if (DB::table('trip_categories')->where('slug', $slug)->exists()) {
            return $slug;
        }
        $target = DB::table('redirects')->where('from_path', '/reis-categorie/'.$slug.'/')->value('to_url');

        return is_string($target) && preg_match('#^/reis-categorie/([a-z0-9-]+)/$#', $target, $found) === 1 ? $found[1] : $slug;
    }

    /**
     * The departure dates of all upcoming trips (for the search bar).
     *
     * @return list<string>
     */
    public function departureDates(): array
    {
        return array_values(array_filter($this->upcoming()->distinct()->orderBy('t.departure_date')
            ->pluck('t.departure_date')->map(fn (mixed $day): ?string => is_string($day) ? substr($day, 0, 10) : null)->all()));
    }

    public function newCount(): int
    {
        return $this->upcoming()->where('t.is_new', true)->count();
    }

    /**
     * One published trip with its texts, photos, guide and categories (also when it has left: the page stays).
     *
     * @return array<string, mixed>|null
     */
    public function trip(string $slug): ?array
    {
        $row = self::selectCard(DB::table('trips as t'))->where('t.published', true)->where('t.slug', $slug)
            ->addSelect(['t.legacy_post', 't.tagline', 't.body_html', 't.duration_days', 't.deposit_cents', 't.price_note',
                't.hero_media_id as hero', 't.gallery_title', 't.gallery_subtitle', 't.guide_id'])->first();
        if ($row === null) {
            return null;
        }
        [$trip] = $this->finishCards(self::rows([$row]));
        $trip = $this->images->attach([$trip], ['hero'])[0];
        $trip['gallery'] = $this->images->list(self::strings(DB::table('trip_gallery')->where('trip_id', $trip['id'])->orderBy('position')->pluck('media_id')->all()));
        $trip['categories'] = self::rows(DB::table('trip_category_links as l')->join('trip_categories as c', 'c.id', '=', 'l.category_id')
            ->where('l.trip_id', $trip['id'])->orderBy('c.kind')->orderBy('c.sort_order')->orderBy('c.name')
            ->get(['c.slug', 'c.name', 'c.kind', 'c.icon'])->all());
        $guide = is_string($trip['guide_id']) ? $this->guideCards([$trip['guide_id']]) : [];
        $trip['guide'] = $guide[0] ?? null;
        // The id stays: the forms of the site (contact, aanmelden) post it as `trip_id`. It is public data, like the slug.
        unset($trip['guide_id']);

        return $trip;
    }

    /**
     * The slug of a published trip by its WordPress id (for the old /aanmelden/?id=… links).
     */
    public function slugByLegacyId(int $legacyId): ?string
    {
        $slug = DB::table('trips')->where('published', true)->where('legacy_post', $legacyId)->value('slug');

        return is_string($slug) ? $slug : null;
    }

    /**
     * The travel types, destinations or other categories with their number of upcoming trips, in the order of the CRM.
     *
     * @return list<array<string, mixed>>
     */
    public function categories(string $kind): array
    {
        $today = self::today();
        $rows = DB::table('trip_categories as c')->where('c.kind', $kind)
            ->select(['c.slug', 'c.name', 'c.icon', 'c.show_on_home', 'c.image_media_id as image'])
            ->selectSub(fn (Builder $count) => $count->from('trip_category_links as l')->join('trips as t', 't.id', '=', 'l.trip_id')
                ->whereColumn('l.category_id', 'c.id')->where('t.published', true)->where('t.departure_date', '>=', $today)
                ->selectRaw('count(*)'), 'trip_count')
            ->orderBy('c.sort_order')->orderBy('c.name')->get()->all();

        return $this->images->attach(self::rows($rows), ['image']);
    }

    /**
     * One category with its texts.
     *
     * @return array<string, mixed>|null
     */
    public function category(string $slug): ?array
    {
        $row = DB::table('trip_categories')->where('slug', $slug)
            ->first(['slug', 'name', 'kind', 'icon', 'intro', 'body_html', 'image_media_id as image']);

        return $row === null ? null : $this->images->attach(self::rows([$row]), ['image'])[0];
    }

    /**
     * All guides that are online, in the order of the CRM.
     *
     * @return list<array<string, mixed>>
     */
    public function guides(): array
    {
        return $this->guideCards(null);
    }

    /**
     * One guide by slug or WordPress id, with the gallery and the upcoming trips.
     *
     * @return array<string, mixed>|null
     */
    public function guide(string $reference): ?array
    {
        $query = DB::table('guides')->where('published', true);
        ctype_digit($reference) && strlen($reference) < 10
            ? $query->where(fn (Builder $inner) => $inner->where('slug', $reference)->orWhere('legacy_post', (int) $reference))
            : $query->where('slug', $reference);
        $id = $query->value('id');
        if (! is_string($id)) {
            return null;
        }
        $guide = $this->guideCards([$id], withText: true)[0] ?? null;
        if ($guide === null) {
            return null;
        }
        $guide['gallery'] = $this->images->list(self::strings(DB::table('guide_media')->where('guide_id', $id)->orderBy('position')->pluck('media_id')->all()));
        $guide['trips'] = $this->finishCards(self::rows(self::selectCard($this->upcoming())->where('t.guide_id', $id)
            ->orderBy('t.departure_date')->get()->all()));

        return $guide;
    }

    /**
     * Guides that are online (all, or only the given ids), with their portrait and second photo.
     *
     * @param  list<string>|null  $ids
     * @return list<array<string, mixed>>
     */
    private function guideCards(?array $ids, bool $withText = false): array
    {
        $columns = ['slug', 'legacy_post', 'name', 'surname', 'city', 'since', 'quote', 'intro', 'portrait_media_id as portrait',
            'header_media_id as image', 'gallery_title', 'gallery_subtitle'];
        $rows = DB::table('guides')->where('published', true)->when($ids !== null, fn (Builder $query) => $query->whereIn('id', $ids ?? []))
            ->select($withText ? [...$columns, 'body_html'] : $columns)->orderBy('sort_order')->orderBy('name')->orderBy('id')->get()->all();

        return $this->images->attach(self::rows($rows), ['portrait', 'image']);
    }

    /**
     * Adds the destinations (names, in order), the card photo and the price of today to trip rows and drops their id.
     *
     * @param  list<array<string, mixed>>  $trips
     * @return list<array<string, mixed>>
     */
    private function finishCards(array $trips): array
    {
        $ids = self::strings(array_column($trips, 'id'));
        $destinations = [];
        foreach (DB::table('trip_category_links as l')->join('trip_categories as c', 'c.id', '=', 'l.category_id')->whereIn('l.trip_id', $ids)
            ->where('c.kind', 'bestemming')->orderBy('c.sort_order')->orderBy('c.name')->get(['l.trip_id', 'c.name']) as $link) {
            if (is_string($link->trip_id) && is_string($link->name)) {
                $destinations[$link->trip_id][] = $link->name;
            }
        }
        $trips = $this->images->attach($trips, ['image']);
        foreach ($trips as $index => $trip) {
            $id = is_string($trip['id'] ?? null) ? $trip['id'] : '';
            $trips[$index]['destinations'] = $destinations[$id] ?? [];
            $trips[$index] = array_replace($trips[$index], CurrentPrice::of(
                is_int($trip['price_cents'] ?? null) ? $trip['price_cents'] : null,
                is_int($trip['old_price_cents'] ?? null) ? $trip['old_price_cents'] : null,
                is_string($trip['offer_until'] ?? null) ? $trip['offer_until'] : null,
            ));
            $trips[$index]['departure_date'] = substr(is_string($trip['departure_date']) ? $trip['departure_date'] : '', 0, 10);
            if (! array_key_exists('guide_id', $trip)) {
                unset($trips[$index]['id']);
            }
        }

        return $trips;
    }

    private function upcoming(): Builder
    {
        return DB::table('trips as t')->where('t.published', true)->where('t.departure_date', '>=', self::today());
    }

    public static function today(): string
    {
        return now('Europe/Amsterdam')->toDateString();
    }

    /**
     * @param  array<mixed>  $rows
     * @return list<array<string, mixed>>
     */
    private static function rows(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            if (is_object($row)) {
                /** @var array<string, mixed> $values */
                $values = get_object_vars($row);
                $result[] = $values;
            }
        }

        return $result;
    }

    /**
     * @param  array<mixed>  $values
     * @return list<string>
     */
    private static function strings(array $values): array
    {
        return array_values(array_filter($values, 'is_string'));
    }
}
