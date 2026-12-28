<?php

namespace Tests\Feature\Bookings;

use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingDirectory;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Trips\Trip;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\Support\ApiContract;

/**
 * The trips to choose from when entering a booking (GET /api/aanmeldingen/reizen), and the test data commands
 * `trips:demo` and `bookings:demo`.
 */
class BookableTripsAndDemoTest extends BookingsTestCase
{
    private const URL = '/api/aanmeldingen/reizen';

    public function test_only_office_with_the_right_for_all_trips_gets_the_trips(): void
    {
        $this->withHeaders(self::SPA_ORIGIN)->getJson(self::URL)->assertUnauthorized();
        foreach ([Role::Editor, Role::Accounting, Role::TripLeader] as $role) {
            $this->actingAs(User::factory()->role($role)->create())->withHeaders(self::SPA_ORIGIN)->getJson(self::URL)->assertForbidden();
        }
    }

    public function test_upcoming_departures_with_the_places_left(): void
    {
        $today = now('Europe/Amsterdam');
        $this->trip('Voorbij', $today->copy()->subDay()->format('Y-m-d'));
        $later = $this->trip('Later', $today->copy()->addDays(40)->format('Y-m-d'));
        $soon = $this->trip('Vandaag', $today->format('Y-m-d'), ['capacity' => 2]);
        $marked = $this->trip('Vol gezet', $today->copy()->addDays(20)->format('Y-m-d'), ['fully_booked' => true]);
        $this->booking($soon);
        $this->booking($soon, null, BookingStatus::Cancelled);
        $this->booking($later);

        $response = $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN)
            ->getJson(self::URL)->assertOk();
        ApiContract::assertMatches($response, 'bookings.trips');
        $items = $response->json('items');
        $this->assertIsArray($items);
        $this->assertSame([$soon->id, $marked->id, $later->id], array_column($items, 'id'));
        $response->assertJsonPath('items.0.booked', 1)->assertJsonPath('items.0.places_left', 1)->assertJsonPath('items.0.full', false)
            ->assertJsonPath('items.1.full', true)->assertJsonPath('items.2.places_left', null)->assertJsonPath('items.2.full', false);

        $this->booking($soon);
        $this->getJson(self::URL)->assertJsonPath('items.0.places_left', 0)->assertJsonPath('items.0.full', true);
    }

    public function test_a_reference_is_found_in_any_case(): void
    {
        $booking = $this->booking($this->trip());
        $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN)
            ->getJson('/api/aanmeldingen?zoek='.strtolower($booking->reference))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $booking->id);
    }

    private function command(string $name): PendingCommand
    {
        $command = $this->artisan($name);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }

    public function test_the_demo_commands_create_trips_and_bookings_once(): void
    {
        $this->command('bookings:demo')->expectsOutput('Aanmeldingen aangemaakt: 3')->assertSuccessful();
        $this->command('bookings:demo')->expectsOutput('Aanmeldingen aangemaakt: 0')->assertSuccessful();
        $this->command('trips:demo')->expectsOutput('Reizen aangemaakt: 0')->assertSuccessful();

        $this->assertSame(2, Trip::query()->where('slug', 'like', 'test-%')->where('published', false)->count());
        $today = now('Europe/Amsterdam')->startOfDay()->toImmutable();
        $this->assertSame($today->addDays(150)->format('Y-m-d'), Trip::query()->where('slug', 'test-schotland')->sole()->departure_date->format('Y-m-d'));
        $this->assertSame(3, Booking::query()->count());
        $confirmed = Booking::query()->where('status', BookingStatus::Confirmed->value)->sole();
        $this->assertNotNull($confirmed->confirmed_at);
        $this->assertSame(2, $confirmed->events()->count());
        $this->assertSame(0, Booking::query()->whereNull('price_cents')->count());
    }

    public function test_the_demo_commands_refuse_in_production(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->command('trips:demo')->expectsOutput('Niet in productie.')->assertFailed();
        $this->command('bookings:demo')->expectsOutput('Niet in productie.')->assertFailed();
        $this->assertSame(0, Trip::query()->count());
    }

    public function test_the_trips_screen_counts_bookings_and_calls_a_trip_without_places_left_full(): void
    {
        $trip = $this->trip('Lapland', now()->addMonth()->toDateString(), ['capacity' => 2]);
        $open = $this->trip('Zonder grens', now()->addMonths(2)->toDateString(), ['capacity' => null]);
        $marked = $this->trip('Aangevinkt', now()->addMonths(3)->toDateString(), ['capacity' => 10, 'fully_booked' => true]);
        $this->booking($trip, null, BookingStatus::Confirmed);
        $this->booking($trip);
        $this->booking($trip, null, BookingStatus::Cancelled);
        $this->booking($open);

        $as = $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN);
        $list = $as->getJson('/api/reizen')->assertOk();
        foreach ([[$trip, 2, true], [$open, 1, false], [$marked, 0, true]] as $index => [$expected, $booked, $full]) {
            $list->assertJsonPath("items.$index.id", $expected->id)->assertJsonPath("items.$index.booked", $booked)->assertJsonPath("items.$index.full", $full);
        }
        $as->getJson('/api/reizen/'.$trip->id)->assertOk()->assertJsonPath('booked', 2)->assertJsonPath('fully_booked', false)->assertJsonPath('full', true);

        // The public site counts the same way: an anonymised booking takes no seat.
        $seats = fn (): mixed => DB::table('trips as t')->where('t.id', $trip->id)->selectRaw(BookingDirectory::seatsTakenSql('t.id').' AS seats')->value('seats');
        $this->assertSame(2, $seats());
        Booking::query()->where('trip_id', $trip->id)->where('status', '!=', 'geannuleerd')->limit(1)->update(['anonymized_at' => now()]);
        $this->assertSame(1, $seats());
        $as->getJson('/api/reizen/'.$trip->id)->assertOk()->assertJsonPath('booked', 1)->assertJsonPath('full', false);
    }
}
