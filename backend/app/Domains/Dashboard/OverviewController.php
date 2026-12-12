<?php

namespace App\Domains\Dashboard;

use App\Domains\Bookings\BookingDirectory;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Guides\GuideDirectory;
use App\Domains\Identity\Permission;
use App\Domains\Identity\User;
use App\Domains\Identity\UserDirectory;
use App\Domains\ParticipantLists\ParticipantListAccess;
use App\Domains\Trips\TripDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * GET /api/overzicht: the start screen of the CRM, only what the role may see.
 *
 * - `todo`: the tiles of "Te doen" (DashboardTiles), `count` null when counting failed;
 * - `departures`: the next departures with the places taken (right reizen, or aanmeldingen for all trips), else null;
 * - `activity`: the latest changes to bookings (right aanmeldingen for all trips), else null;
 * - `guide`: for a trip leader their own departures with the window for special data, else null.
 *
 * A part that fails is null and named in `failed`; only the kind of error is logged, never a message that could hold
 * values.
 */
class OverviewController
{
    private const DEPARTURES = 8;

    private const ACTIVITY = 8;

    public function __invoke(
        Request $request,
        DashboardTiles $tiles,
        BookingDirectory $bookings,
        TripDirectory $trips,
        UserDirectory $users,
        GuideDirectory $guides,
        ParticipantListAccess $lists,
    ): JsonResponse {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);
        $failed = [];
        $part = function (string $name, callable $load) use (&$failed): mixed {
            try {
                return $load();
            } catch (Throwable $error) {
                logger()->error('Overview: part '.$name.' could not be loaded ('.$error::class.').');
                $failed[] = $name;

                return null;
            }
        };

        $todo = [];
        foreach ($tiles->visibleTo($viewer) as $tile) {
            $counted = $part('todo.'.$tile['key'], $tile['count']);
            $todo[] = [
                'key' => $tile['key'], 'label' => $tile['label'], 'href' => $tile['href'],
                'count' => is_array($counted) ? $counted['count'] : null,
                'at_least' => is_array($counted) && $counted['at_least'],
            ];
        }

        $seesTrips = $viewer->hasPermission(Permission::Trips) || $viewer->hasGlobalPermission(Permission::Bookings);
        $departures = $seesTrips ? $part('departures', function () use ($bookings, $trips): array {
            $upcoming = $trips->upcoming(self::DEPARTURES);
            $booked = $bookings->activeCounts(array_column($upcoming, 'id'));

            return array_map(fn (array $trip): array => $trip + ['booked' => $booked[$trip['id']] ?? 0], $upcoming);
        }) : null;

        $activity = $viewer->hasGlobalPermission(Permission::Bookings) ? $part('activity', function () use ($bookings, $users): array {
            $events = $bookings->recentEvents(self::ACTIVITY);
            $names = $users->namesFor(array_filter(array_column($events, 'actor_id')));

            return array_map(fn (array $event): array => [
                'booking_id' => $event['booking_id'],
                'reference' => $event['reference'],
                'description' => $this->describe($event['from_status'], $event['to_status']),
                'actor_name' => $event['actor_id'] === null ? null : ($names[$event['actor_id']] ?? null),
                'created_at' => CarbonImmutable::instance($event['created_at'])->toIso8601String(),
            ], $events);
        }) : null;

        $guide = $lists->isScoped($viewer) && $viewer->hasPermission(Permission::ExportParticipants)
            ? $part('guide', fn (): array => $this->guideOverview($viewer, $lists, $bookings, $trips, $guides, $users)) : null;

        return response()->json([
            'todo' => $todo,
            'departures' => $departures,
            'activity' => $activity,
            'guide' => $guide,
            'failed' => $failed,
        ]);
    }

    private function describe(?BookingStatus $from, ?BookingStatus $to): string
    {
        if ($to !== null && $from !== null && $to !== $from) {
            return 'van '.mb_strtolower($from->label()).' naar '.mb_strtolower($to->label());
        }
        if ($to !== null && $from === null) {
            return 'aangemaakt als '.mb_strtolower($to->label());
        }

        return 'notitie toegevoegd';
    }

    /**
     * The trip leader's own departures: participants, and whether the window for special data is open. A departure
     * stays until the window after the return is closed.
     *
     * @return array{guide_name: string|null, window: string, trips: list<array<string, mixed>>}
     */
    private function guideOverview(User $viewer, ParticipantListAccess $lists, BookingDirectory $bookings, TripDirectory $trips, GuideDirectory $guides, UserDirectory $users): array
    {
        $window = $lists->window();
        $guideId = $users->guideIdOf($viewer->id);
        $name = $guideId === null ? null : ($guides->namesFor([$guideId])[$guideId] ?? null);
        $ids = $lists->tripIds($viewer) ?? [];
        $counts = $bookings->activeCounts($ids);
        $rows = [];
        foreach ($trips->summariesFor($ids) as $trip) {
            $departure = CarbonImmutable::parse($trip['departure_date'], 'Europe/Amsterdam');
            $return = $departure->addDays(max($trip['duration_days'] ?? 1, 1) - 1);
            $closes = $return->addDays($window->after);
            $today = CarbonImmutable::now('Europe/Amsterdam')->startOfDay();
            if ($closes->lessThan($today)) {
                continue;
            }
            $rows[] = [
                'id' => $trip['id'],
                'title' => $trip['title'],
                'code' => $trip['code'],
                'departure_date' => $departure->format('Y-m-d'),
                'return_date' => $return->format('Y-m-d'),
                'opens_on' => $departure->subDays($window->before)->format('Y-m-d'),
                'closes_on' => $closes->format('Y-m-d'),
                'in_window' => $window->contains($trip['departure_date'], $trip['duration_days']),
                'departs_soon' => $departure->betweenIncluded($today, $today->addDays(30)),
                'participant_count' => $counts[$trip['id']] ?? 0,
            ];
        }
        usort($rows, fn (array $left, array $right): int => [$left['departure_date'], $left['id']] <=> [$right['departure_date'], $right['id']]);

        return ['guide_name' => $name, 'window' => $window->describe(), 'trips' => array_slice($rows, 0, 50)];
    }
}
