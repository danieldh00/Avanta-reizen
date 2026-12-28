<?php

namespace App\Domains\ParticipantLists;

use App\Domains\Bookings\BookingDirectory;
use App\Domains\Identity\User;
use App\Domains\Trips\TripDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/deelnemerslijsten: the departures with bookings the user may export a list for (right export.deelnemers),
 * upcoming first, with the categories of special data the user may choose per trip. A trip stays in the list until 30
 * days after its return, or longer when the window of the trip leader is longer. With `eerder=1` office gets the trips
 * from before that, latest first.
 */
class ListParticipantListsController
{
    /** How long after the return a trip at least stays in the list. */
    private const LOOKBACK_DAYS = 30;

    public function __invoke(Request $request, ParticipantListAccess $access, BookingDirectory $bookings, TripDirectory $trips): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);

        $today = CarbonImmutable::now('Europe/Amsterdam')->format('Y-m-d');
        $window = $access->window();
        // The filter sits in the query, so old trips cannot push out coming ones.
        $from = CarbonImmutable::now('Europe/Amsterdam')->subDays(max(self::LOOKBACK_DAYS, $window->after))->format('Y-m-d');
        $earlier = $request->boolean('eerder') && ! $access->isScoped($viewer);
        $recent = $earlier ? $trips->idsReturnedBefore($from) : $trips->idsReturningFrom($from, $access->tripIds($viewer));
        $counts = $bookings->activeCounts($recent);
        $items = [];
        foreach ($trips->summariesFor(array_map('strval', array_keys($counts))) as $trip) {
            $inWindow = $window->contains($trip['departure_date'], $trip['duration_days']);
            $items[] = [
                'id' => $trip['id'],
                'title' => $trip['title'],
                'code' => $trip['code'],
                'departure_date' => $trip['departure_date'],
                'participant_count' => $counts[$trip['id']] ?? 0,
                'in_window' => $inWindow,
                'categories' => array_map(fn (ParticipantCategory $category): string => $category->value, $access->categories($viewer, $inWindow)),
            ];
        }
        usort($items, fn (array $left, array $right): int => [$left['departure_date'] < $today, $left['departure_date'], $left['id']]
            <=> [$right['departure_date'] < $today, $right['departure_date'], $right['id']]);
        if ($earlier) {
            $items = array_reverse($items);
        }

        return response()->json([
            'items' => $items,
            'earlier' => $earlier,
            'limited' => $access->isScoped($viewer),
            'window' => $access->isScoped($viewer) ? $window->describe() : null,
            'categories' => array_map(fn (ParticipantCategory $category): array => ['slug' => $category->value, 'label' => $category->label()], ParticipantCategory::cases()),
        ]);
    }
}
