<?php

namespace Tests\Feature\Dashboard;

use App\Domains\Bookings\BookingEvent;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Dashboard\DashboardTiles;
use App\Domains\Identity\Permission;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Bookings\BookingsTestCase;
use Tests\Support\ApiContract;

/**
 * The overview: tiles, departures, activity and the trip leader's own departures, each only for the role that may see
 * it, and a part that fails does not take the rest down.
 */
class OverviewTest extends BookingsTestCase
{
    /**
     * @return TestResponse<Response>
     */
    private function overview(User $user): TestResponse
    {
        return $this->actingAs($user)->withHeaders(self::SPA_ORIGIN)->get('/api/overzicht');
    }

    public function test_it_needs_a_session(): void
    {
        $this->getJson('/api/overzicht')->assertUnauthorized();
    }

    public function test_office_sees_tiles_departures_and_activity(): void
    {
        $soon = $this->trip('Binnenkort', CarbonImmutable::now('Europe/Amsterdam')->addDays(20)->format('Y-m-d'), ['capacity' => 15, 'published' => false]);
        $this->trip('Voorbij', '2020-01-01', ['published' => true, 'guide_id' => $this->guide('Gids')->id]);
        $first = $this->booking($soon);
        $this->booking($soon, status: BookingStatus::Confirmed);
        $this->booking($soon, status: BookingStatus::Cancelled);
        $this->person(['email' => 'dubbel@example.com'])->forceFill(['duplicate_of' => $first->person_id])->save();
        $office = User::factory()->role(Role::Office)->create(['name' => 'Kantoor Een']);
        $event = new BookingEvent(['from_status' => BookingStatus::New, 'to_status' => BookingStatus::Confirmed, 'actor_id' => $office->id]);
        $event->booking_id = $first->id;
        $event->save();

        $response = $this->overview($office)->assertOk();
        ApiContract::assertMatches($response, 'overview.show');

        $response->assertJsonPath('todo.*.key', ['new-bookings', 'duplicates', 'draft-trips', 'late-payments', 'cancelled-payments'])
            ->assertJsonPath('todo.0.count', 1)
            ->assertJsonPath('todo.1.count', 1)
            ->assertJsonPath('todo.2.count', 1)
            ->assertJsonPath('departures.*.title', ['Binnenkort'])
            ->assertJsonPath('departures.0.booked', 2)
            ->assertJsonPath('departures.0.capacity', 15)
            ->assertJsonPath('departures.0.published', false)
            ->assertJsonPath('activity.0.reference', $first->reference)
            ->assertJsonPath('activity.0.description', 'van nieuw naar bevestigd')
            ->assertJsonPath('activity.0.actor_name', 'Kantoor Een')
            ->assertJsonPath('guide', null)
            ->assertJsonPath('failed', []);
    }

    public function test_every_role_only_gets_its_own_parts(): void
    {
        $accounting = $this->overview(User::factory()->role(Role::Accounting)->create())->assertOk();
        $accounting->assertJsonPath('todo.*.key', ['duplicates', 'late-payments', 'cancelled-payments'])->assertJsonPath('departures', null)->assertJsonPath('activity', null);

        $editor = $this->overview(User::factory()->role(Role::Editor)->create())->assertOk();
        $editor->assertJsonPath('todo', [])->assertJsonPath('departures', null)->assertJsonPath('activity', null)->assertJsonPath('guide', null);
    }

    public function test_a_failing_tile_is_marked_and_the_rest_still_shows(): void
    {
        app(DashboardTiles::class)->add('broken', Permission::Bookings, 'Kapot', '/app/x', fn (): array => throw new \RuntimeException('secret value 123'));
        $office = User::factory()->role(Role::Office)->create();

        $this->overview($office)->assertOk()
            ->assertJsonPath('failed', ['todo.broken'])
            ->assertJsonPath('todo.5.key', 'broken')
            ->assertJsonPath('todo.5.count', null)
            ->assertJsonPath('todo.0.count', 0);
        $this->assertStringNotContainsString('secret value', (string) file_get_contents(storage_path('logs/laravel.log')));
    }

    public function test_the_trip_leader_sees_own_departures_with_the_window(): void
    {
        $guide = $this->guide('Jan');
        $near = $this->trip('Dichtbij', CarbonImmutable::now('Europe/Amsterdam')->addDays(10)->format('Y-m-d'), ['guide_id' => $guide->id, 'duration_days' => 8]);
        $this->trip('Voorbij', '2020-05-01', ['guide_id' => $guide->id]);
        $this->booking($near);
        $this->booking($near);
        $this->booking($near, status: BookingStatus::Cancelled);
        $this->booking($this->trip('Ander', '2999-01-01', ['guide_id' => $this->guide('Piet')->id]));
        $leader = User::factory()->role(Role::TripLeader)->create();
        User::query()->whereKey($leader->id)->update(['guide_id' => $guide->id]);

        $this->overview($leader)->assertOk()
            ->assertJsonPath('todo', [])
            ->assertJsonPath('departures', null)
            ->assertJsonPath('guide.guide_name', 'Jan')
            ->assertJsonPath('guide.trips.*.title', ['Dichtbij'])
            ->assertJsonPath('guide.trips.0.participant_count', 2)
            ->assertJsonPath('guide.trips.0.in_window', true)
            ->assertJsonPath('guide.trips.0.departs_soon', true)
            ->assertJsonPath('guide.window', 'vanaf 14 dagen vóór vertrek tot en met de terugkomstdag');
    }

    public function test_a_trip_leader_without_a_profile_gets_no_name_and_no_trips(): void
    {
        $this->booking($this->trip());
        $this->overview(User::factory()->role(Role::TripLeader)->create())->assertOk()
            ->assertJsonPath('guide.guide_name', null)
            ->assertJsonPath('guide.trips', []);
    }
}
