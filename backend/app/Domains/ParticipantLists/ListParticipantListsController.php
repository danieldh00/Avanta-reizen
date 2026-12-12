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
 * upcoming first, with the categories of special data the user may choose per trip.
 */
class ListParticipantListsController
{
    public function __invoke(Request $request, ParticipantListAccess $access, BookingDirectory $bookings, TripDirectory $trips): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);

        $counts = $bookings->activeCounts($access->tripIds($viewer));
        $window = $access->window();
        $today = CarbonImmutable::now('Europe/Amsterdam')->format('Y-m-d');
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

        return response()->json([
            'items' => $items,
            'limited' => $access->isScoped($viewer),
            'window' => $access->isScoped($viewer) ? $window->describe() : null,
            'categories' => array_map(fn (ParticipantCategory $category): array => ['slug' => $category->value, 'label' => $category->label()], ParticipantCategory::cases()),
        ]);
    }
}
