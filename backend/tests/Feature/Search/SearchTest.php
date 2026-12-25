<?php

namespace Tests\Feature\Search;

use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Bookings\BookingsTestCase;
use Tests\Support\ApiContract;

/**
 * Search over the CRM: per source only with the right, every word must occur, a short term finds nothing.
 */
class SearchTest extends BookingsTestCase
{
    /**
     * @return TestResponse<Response>
     */
    private function search(User $user, string $term): TestResponse
    {
        return $this->actingAs($user)->withHeaders(self::SPA_ORIGIN)->get('/api/zoeken?q='.urlencode($term));
    }

    public function test_it_needs_a_session(): void
    {
        $this->getJson('/api/zoeken?q=anne')->assertUnauthorized();
    }

    public function test_office_finds_bookings_persons_and_trips_with_links(): void
    {
        $trip = $this->trip('Noorwegen', '2999-07-01', ['trip_code' => 'NO27']);
        $person = $this->person(['last_name' => 'Zoeknaam', 'email' => 'zoek@example.com']);
        $booking = $this->booking($trip, $person);
        $office = User::factory()->role(Role::Office)->create();

        $response = $this->search($office, 'zoeknaam')->assertOk();
        ApiContract::assertMatches($response, 'search.show');
        $response->assertJsonPath('groups.*.key', ['aanmeldingen', 'deelnemers'])
            ->assertJsonPath('groups.0.items.0.href', '/app/aanmeldingen/'.$booking->id)
            ->assertJsonPath('groups.0.items.0.detail', 'Noorwegen, 01-07-2999')
            ->assertJsonPath('groups.1.items.0.href', '/app/deelnemers/'.$person->id)
            ->assertJsonPath('groups.1.items.0.label', 'Zoeknaam, Anne');

        $this->search($office, 'no27')->assertJsonPath('groups.*.key', ['reizen'])->assertJsonPath('groups.0.items.0.label', 'Noorwegen (NO27)');
        $this->search($office, $booking->reference)->assertJsonPath('groups.0.key', 'aanmeldingen');
        // A reference together with another word still finds the booking.
        $this->search($office, $booking->reference.' zoeknaam')->assertJsonFragment(['href' => '/app/aanmeldingen/'.$booking->id]);
    }

    public function test_every_word_must_occur_and_wildcards_are_literal(): void
    {
        $this->person(['last_name' => 'Janssen', 'email' => 'j@example.com', 'city' => 'Ede']);
        $office = User::factory()->role(Role::Office)->create();

        $this->search($office, 'janssen ede')->assertJsonPath('groups.0.key', 'deelnemers');
        $this->search($office, 'janssen zwolle')->assertJsonPath('groups', []);
        $this->search($office, 'ja%')->assertJsonPath('groups', []);
        $this->search($office, '%%')->assertJsonPath('groups', []);
    }

    public function test_a_short_term_finds_nothing_and_says_so(): void
    {
        $office = User::factory()->role(Role::Office)->create();

        $this->search($office, 'a')->assertOk()->assertJsonPath('too_short', true)->assertJsonPath('groups', []);
        $this->search($office, '')->assertOk()->assertJsonPath('too_short', false)->assertJsonPath('groups', []);
    }

    public function test_each_source_follows_the_rights_of_the_role(): void
    {
        $this->person(['last_name' => 'Rechtennaam', 'email' => 'r@example.com']);
        $this->trip('Rechtenreis');

        $this->search(User::factory()->role(Role::Accounting)->create(), 'rechten')
            ->assertJsonPath('groups.*.key', ['deelnemers']);
        $this->search(User::factory()->role(Role::Editor)->create(), 'rechten')->assertJsonPath('groups', []);
        $this->search(User::factory()->role(Role::TripLeader)->create(), 'rechten')
            ->assertJsonPath('groups', [])->assertJsonPath('searchable', false);
    }

    public function test_there_are_at_most_five_hits_per_source_and_a_flag_for_more(): void
    {
        foreach (range(1, 6) as $number) {
            $this->person(['last_name' => 'Meervoud', 'first_names' => 'Nummer'.$number, 'email' => 'm'.$number.'@example.com']);
        }
        $office = User::factory()->role(Role::Office)->create();

        $response = $this->search($office, 'meervoud')->assertOk();
        $response->assertJsonCount(5, 'groups.0.items')->assertJsonPath('groups.0.more', true);
    }

    public function test_users_are_found_by_those_with_the_right_on_users(): void
    {
        User::factory()->role(Role::Office)->create(['name' => 'Gezocht Persoon', 'email' => 'gezocht@example.com']);
        $admin = User::factory()->role(Role::Administrator)->create();

        $this->search($admin, 'gezocht')->assertJsonPath('groups.*.key', ['gebruikers']);
    }

    public function test_a_guide_is_found_by_surname(): void
    {
        $guide = $this->guide('Jan');
        $guide->surname = 'Achternaam';
        $guide->save();

        $this->search(User::factory()->role(Role::Office)->create(), 'jan achternaam')
            ->assertJsonPath('groups.0.items.0.label', 'Jan Achternaam')
            ->assertJsonPath('groups.0.items.0.href', '/app/reisleiders/'.$guide->id);
    }
}
