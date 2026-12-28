<?php

namespace Tests\Feature\ParticipantLists;

use App\Domains\Audit\AuditEntry;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Persons\ConsentKind;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Bookings\BookingsTestCase;
use Tests\Support\ApiContract;

/**
 * Participant lists: who sees which trips, what the file holds per category and right, the window of the trip
 * leader, the limits and the audit trail.
 */
class ParticipantListsTest extends BookingsTestCase
{
    private function office(): User
    {
        return User::factory()->role(Role::Office)->create(['name' => 'Kantoor Een']);
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array<string, list<array<int, mixed>>> sheet name => rows
     */
    private function sheets(TestResponse $response): array
    {
        $file = $response->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $file);
        $reader = new Reader;
        $reader->open($file->getFile()->getPathname());
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();

        return $sheets;
    }

    /**
     * @return TestResponse<Response>
     */
    private function fetch(User $user, string $url): TestResponse
    {
        return $this->actingAs($user)->withHeaders(self::SPA_ORIGIN)->get($url);
    }

    public function test_it_needs_a_session_and_the_right(): void
    {
        $trip = $this->trip();
        $this->getJson('/api/deelnemerslijsten')->assertUnauthorized();
        $this->getJson('/api/deelnemerslijsten/'.$trip->id.'.xlsx')->assertUnauthorized();
        foreach ([Role::Accounting, Role::Editor] as $role) {
            $user = User::factory()->role($role)->create();
            $this->fetch($user, '/api/deelnemerslijsten')->assertForbidden();
            $this->fetch($user, '/api/deelnemerslijsten/'.$trip->id.'.xlsx')->assertForbidden();
        }
    }

    public function test_the_overview_lists_trips_with_active_bookings_upcoming_first(): void
    {
        $past = $this->trip('Oud', now('Europe/Amsterdam')->subDays(10)->format('Y-m-d'));
        $soon = $this->trip('Binnenkort', '2999-07-01');
        $empty = $this->trip('Leeg', '2999-08-01');
        $this->booking($past);
        $this->booking($soon);
        $this->booking($soon);
        $this->booking($soon, status: BookingStatus::Cancelled);
        $this->booking($empty, status: BookingStatus::Cancelled);

        $overview = $this->fetch($this->office(), '/api/deelnemerslijsten')->assertOk();
        ApiContract::assertMatches($overview, 'participant-lists.index');
        $overview
            ->assertJsonPath('items.*.title', ['Binnenkort', 'Oud'])
            ->assertJsonPath('items.0.participant_count', 2)
            ->assertJsonPath('categories.*.slug', ['identiteit', 'gezondheid', 'religie'])
            ->assertJsonPath('limited', false)
            ->assertJsonPath('window', null);
    }

    public function test_old_trips_never_push_out_coming_ones(): void
    {
        foreach (range(1, 301) as $number) {
            $this->booking($this->trip('Oud '.$number, '2019-01-01'));
        }
        $this->booking($this->trip('Morgen', now('Europe/Amsterdam')->addDay()->format('Y-m-d')));

        $this->fetch($this->office(), '/api/deelnemerslijsten')->assertOk()->assertJsonPath('items.*.title', ['Morgen']);
    }

    public function test_the_file_holds_the_booking_data_and_sorts_by_name(): void
    {
        $trip = $this->trip('Noorwegen', '2999-07-01', ['trip_code' => 'NO27']);
        $this->booking($trip, $this->person(['last_name' => 'Zwart', 'email' => 'z@example.com', 'gender' => 'man']));
        $this->booking($trip, $this->person(['last_name' => 'Bakker', 'email' => 'b@example.com']));
        $this->booking($trip, $this->person(['last_name' => 'Weg', 'email' => 'w@example.com']), BookingStatus::Cancelled);

        $response = $this->fetch($this->office(), '/api/deelnemerslijsten/'.$trip->id.'.xlsx')->assertOk();

        $this->assertStringContainsString('deelnemerslijst-no27-', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $sheets = $this->sheets($response);
        $this->assertSame(['Deelnemers', 'Over deze lijst'], array_keys($sheets));
        $this->assertSame(['Bakker', 'Zwart'], array_column(array_slice($sheets['Deelnemers'], 1), 4));
        $this->assertSame('Man', $sheets['Deelnemers'][2][7]);
        $this->assertSame(2, $sheets['Over deze lijst'][4][1]);
        $this->assertSame('geen', $sheets['Over deze lijst'][8][1]);
    }

    public function test_special_data_only_with_the_category_the_right_and_a_consent(): void
    {
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $this->booking($trip, $this->person(['last_name' => 'Een', 'email' => 'een@example.com'], [
            'identity_data' => ['birth_date' => '2001-02-03', 'document_type' => 'paspoort', 'document_number' => 'NX1'],
            'health_data' => ['particulars' => 'Notenallergie'],
            'special_data' => ['church' => 'PKN'],
        ], [ConsentKind::Health]));
        $url = '/api/deelnemerslijsten/'.$trip->id.'.xlsx';

        $plain = $this->sheets($this->fetch($this->office(), $url));
        $this->assertCount(22, $plain['Deelnemers'][0]);

        $admin = User::factory()->role(Role::Administrator)->create();
        $sheets = $this->sheets($this->fetch($admin, $url.'?identiteit=1&gezondheid=1&religie=1')->assertOk());
        $header = $sheets['Deelnemers'][0];
        $row = array_combine(array_map(fn (mixed $label): string => is_string($label) ? $label : '', $header), $sheets['Deelnemers'][1]);
        $this->assertSame('03-02-2001', $row['Geboortedatum']);
        $this->assertSame('Paspoort', $row['Paspoort of ID-kaart']);
        $this->assertSame('Notenallergie', $row['Medische bijzonderheden']);
        $this->assertSame('', $row['Noodnummer']);
        $this->assertSame('(geen toestemming)', $row['Kerkgenootschap']);

        // Office has no right on the church.
        $this->fetch($this->office(), $url.'?religie=1')->assertForbidden();
    }

    public function test_the_trip_leader_sees_only_own_trips_with_the_limited_list(): void
    {
        $guide = $this->guide();
        $own = $this->trip('Eigen', '2999-07-01', ['guide_id' => $guide->id]);
        $other = $this->trip('Ander', '2999-07-01', ['guide_id' => $this->guide('Piet')->id]);
        $this->booking($own, $this->person(['last_name' => 'Jansen', 'email' => 'j@example.com', 'city' => 'Ede'], ['health_data' => ['particulars' => 'x']], [ConsentKind::Health]));
        $this->booking($other);
        $leader = User::factory()->role(Role::TripLeader)->create();
        User::query()->whereKey($leader->id)->update(['guide_id' => $guide->id]);

        $this->fetch($leader, '/api/deelnemerslijsten')->assertOk()
            ->assertJsonPath('items.*.title', ['Eigen'])
            ->assertJsonPath('limited', true)
            ->assertJsonPath('window', 'vanaf 14 dagen vóór vertrek tot en met de terugkomstdag')
            ->assertJsonPath('items.0.categories', []);

        $sheets = $this->sheets($this->fetch($leader, '/api/deelnemerslijsten/'.$own->id.'.xlsx')->assertOk());
        $this->assertSame(['Nr.', 'Achternaam', 'Roepnaam', 'Voornamen', 'Mobiel', 'E-mailadres'], $sheets['Deelnemers'][0]);
        $this->assertSame('Jansen', $sheets['Deelnemers'][1][1]);
        $this->assertSame('0612345678', $sheets['Deelnemers'][1][4]);

        $this->fetch($leader, '/api/deelnemerslijsten/'.$other->id.'.xlsx')->assertNotFound();
        $this->fetch($leader, '/api/deelnemerslijsten/'.$own->id.'.xlsx?gezondheid=1')->assertForbidden();
    }

    public function test_the_trip_leader_gets_special_data_inside_the_window_only(): void
    {
        $guide = $this->guide();
        $soon = CarbonImmutable::now('Europe/Amsterdam')->addDays(10)->format('Y-m-d');
        $far = CarbonImmutable::now('Europe/Amsterdam')->addDays(40)->format('Y-m-d');
        $near = $this->trip('Dichtbij', $soon, ['guide_id' => $guide->id]);
        $away = $this->trip('Ver', $far, ['guide_id' => $guide->id]);
        foreach ([$near, $away] as $trip) {
            $this->booking($trip, $this->person(['email' => $trip->title.'@example.com'], ['health_data' => ['particulars' => 'Astma']], [ConsentKind::Health]));
        }
        $leader = User::factory()->role(Role::TripLeader)->create();
        User::query()->whereKey($leader->id)->update(['guide_id' => $guide->id]);

        $this->fetch($leader, '/api/deelnemerslijsten')->assertOk()
            ->assertJsonPath('items.0.title', 'Dichtbij')
            ->assertJsonPath('items.0.categories', ['identiteit', 'gezondheid'])
            ->assertJsonPath('items.1.title', 'Ver')
            ->assertJsonPath('items.1.categories', []);

        $sheets = $this->sheets($this->fetch($leader, '/api/deelnemerslijsten/'.$near->id.'.xlsx?gezondheid=1')->assertOk());
        $this->assertContains('Astma', $sheets['Deelnemers'][1]);
        $this->fetch($leader, '/api/deelnemerslijsten/'.$away->id.'.xlsx?gezondheid=1')->assertForbidden();

        $group = app(SettingsRegistry::class)->group('reisleider');
        $this->assertNotNull($group);
        $section = $group->section('venster');
        $this->assertNotNull($section);
        app(SettingsService::class)->update($group, $section, ['guide_window_days_before' => 60], null);
        $this->fetch($leader, '/api/deelnemerslijsten/'.$away->id.'.xlsx?gezondheid=1')->assertOk();
    }

    public function test_a_trip_leader_without_a_guide_profile_sees_nothing(): void
    {
        $trip = $this->trip();
        $this->booking($trip);
        $leader = User::factory()->role(Role::TripLeader)->create();

        $this->fetch($leader, '/api/deelnemerslijsten')->assertOk()->assertJsonPath('items', []);
        $this->fetch($leader, '/api/deelnemerslijsten/'.$trip->id.'.xlsx')->assertNotFound();
    }

    public function test_an_unknown_trip_is_404_and_each_export_is_audited_per_category(): void
    {
        $office = $this->office();
        $this->fetch($office, '/api/deelnemerslijsten/'.fake()->uuid().'.xlsx')->assertNotFound();

        $trip = $this->trip();
        $this->booking($trip);
        $this->fetch($office, '/api/deelnemerslijsten/'.$trip->id.'.xlsx?identiteit=1')->assertOk();

        $actions = AuditEntry::query()->orderBy('occurred_at')->pluck('action')->all();
        $this->assertSame(['participant_list.exported', 'participant_list.exported.identiteit'], $actions);
        $entry = AuditEntry::query()->where('action', 'participant_list.exported')->firstOrFail();
        $this->assertSame(['trip_id' => $trip->id], $entry->metadata);
    }

    public function test_exports_are_limited_per_user(): void
    {
        $trip = $this->trip();
        $this->booking($trip);
        $office = $this->office();
        for ($i = 0; $i < 30; $i++) {
            $this->fetch($office, '/api/deelnemerslijsten/'.$trip->id.'.xlsx')->assertOk();
        }
        $this->fetch($office, '/api/deelnemerslijsten/'.$trip->id.'.xlsx')->assertStatus(429);
    }

    public function test_a_long_trip_stays_until_after_its_return_and_office_finds_earlier_trips(): void
    {
        $day = fn (int $ago): string => now('Europe/Amsterdam')->subDays($ago)->format('Y-m-d');
        $this->booking($this->trip('Lang', $day(45), ['duration_days' => 21]));
        $this->booking($this->trip('Weg', $day(45), ['duration_days' => 10]));
        $this->booking($this->trip('Eerder weg', $day(400)));
        $office = $this->office();

        $this->fetch($office, '/api/deelnemerslijsten')->assertOk()->assertJsonPath('items.*.title', ['Lang'])->assertJsonPath('earlier', false);
        $this->fetch($office, '/api/deelnemerslijsten?eerder=1')->assertOk()
            ->assertJsonPath('items.*.title', ['Weg', 'Eerder weg'])->assertJsonPath('earlier', true);
    }

    public function test_a_parent_is_only_listed_for_who_is_under_16_at_the_departure(): void
    {
        $trip = $this->trip('Noorwegen', '2999-07-01');
        foreach (['Jong' => '2983-07-02', 'Oud' => '2983-07-01'] as $name => $birth) {
            $this->booking($trip, $this->person(['last_name' => $name, 'email' => $name.'@example.com'], [
                'identity_data' => ['birth_date' => $birth], 'guardian_data' => ['guardian_name' => 'Ouder van '.$name],
            ]));
        }
        $rows = $this->sheets($this->fetch($this->office(), '/api/deelnemerslijsten/'.$trip->id.'.xlsx?gezondheid=1')->assertOk())['Deelnemers'];
        $column = array_search('Ouder of voogd', $rows[0], true);
        $this->assertIsInt($column);
        $this->assertSame(['Ouder van Jong', ''], [$rows[1][$column], $rows[2][$column]]);
    }
}
