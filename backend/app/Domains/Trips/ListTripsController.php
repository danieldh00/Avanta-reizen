<?php

namespace App\Domains\Trips;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * GET /api/reizen?zoek=&status=&pagina=: trips by departure date, 50 per page. `status` is "komend" (default:
 * departure today or later, soonest first), "voorbij" (latest first), "concept" (offline) or "alle". `zoek` searches
 * title and trip code. The counts per status are for the quick filters.
 */
class ListTripsController
{
    private const PAGE_SIZE = 50;

    private const STATUSES = ['komend', 'voorbij', 'concept', 'alle'];

    public function __invoke(Request $request, TripPresenter $presenter): JsonResponse
    {
        $search = trim($request->string('zoek')->limit(100, '')->value());
        $status = in_array($request->query('status'), self::STATUSES, true) ? (string) $request->query('status') : 'komend';
        $page = max(1, min(10_000, $request->integer('pagina', 1)));
        $today = Carbon::now('Europe/Amsterdam')->toDateString();

        $base = Trip::query();
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $base->where(fn ($inner) => $inner->where('title', 'ilike', $pattern)->orWhere('trip_code', 'ilike', $pattern));
        }
        $counts = (clone $base)->toBase()->selectRaw(
            'count(*) FILTER (WHERE departure_date >= ?) AS komend, count(*) FILTER (WHERE departure_date < ?) AS voorbij, '
            .'count(*) FILTER (WHERE NOT published) AS concept, count(*) AS alle', [$today, $today])->first();

        $query = (clone $base)->select(['id', 'slug', 'title', 'trip_code', 'departure_date', 'price_cents', 'capacity',
            'fully_booked', 'published', 'guide_id']);
        match ($status) {
            'komend' => $query->where('departure_date', '>=', $today)->orderBy('departure_date'),
            'voorbij' => $query->where('departure_date', '<', $today)->orderByDesc('departure_date'),
            'concept' => $query->where('published', false)->orderBy('departure_date'),
            default => $query->orderByDesc('departure_date'),
        };
        $paginator = $query->orderBy('title')->orderBy('id')->paginate(self::PAGE_SIZE, page: $page);

        return response()->json([
            'items' => $presenter->summaries($paginator->items()),
            'page' => $paginator->currentPage(),
            'pages' => $paginator->lastPage(),
            'total' => $paginator->total(),
            'counts' => array_map(fn (mixed $count): int => is_numeric($count) ? (int) $count : 0, (array) $counts),
        ]);
    }
}
