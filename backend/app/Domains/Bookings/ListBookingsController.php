<?php

namespace App\Domains\Bookings;

use App\Domains\Identity\User;
use App\Domains\Persons\PersonDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/aanmeldingen?status=&reis=&zoek=&pagina=: bookings, newest first, 50 per page, within the scope of the user
 * (BookingScope). `zoek` searches the person (name, e-mail address, city) and the reference. The counts per status
 * follow the search and the trip, not the status filter, for the chips above the list.
 */
class ListBookingsController
{
    private const PAGE_SIZE = 50;

    public function __invoke(Request $request, BookingScope $scope, PersonDirectory $persons, BookingPresenter $presenter): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);
        $page = max(1, min(10_000, $request->integer('pagina', 1)));
        $status = BookingStatus::tryFrom($request->string('status')->value());
        $trip = $request->string('reis')->value();
        $search = trim($request->string('zoek')->limit(100, '')->value());

        $query = $scope->apply(Booking::query(), $viewer);
        if ($trip !== '' && preg_match('/^[0-9a-f-]{36}$/i', $trip) === 1) {
            $query->where('trip_id', $trip);
        }
        if ($search !== '') {
            $query->where(function ($where) use ($persons, $search): void {
                $persons->whereMatches($where, 'person_id', $search);
                // References are stored in capitals (unique index on reference).
                $where->orWhere('reference', mb_strtoupper($search));
            });
        }

        $counts = (clone $query)->toBase()->selectRaw('status, count(*) AS total')->groupBy('status')->pluck('total', 'status');
        $paginator = (clone $query)->when($status !== null, fn ($filtered) => $filtered->where('status', $status?->value))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(self::PAGE_SIZE, page: $page);

        return response()->json([
            'items' => $presenter->summaries(array_values($paginator->items())),
            'page' => $paginator->currentPage(),
            'pages' => $paginator->lastPage(),
            'total' => $paginator->total(),
            'counts' => array_map(fn (BookingStatus $each): array => [
                'value' => $each->value, 'label' => $each->label(), 'total' => is_numeric($counts[$each->value] ?? null) ? (int) $counts[$each->value] : 0,
            ], BookingStatus::cases()),
        ]);
    }
}
