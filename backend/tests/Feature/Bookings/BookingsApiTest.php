<?php

namespace Tests\Feature\Bookings;

use App\Domains\Audit\AuditEntry;
use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Persons\Consent;
use App\Domains\Persons\Person;
use App\Domains\Persons\PersonBlock;
use Tests\Support\ApiContract;

/**
 * Bookings over the API: rights and the trip leader's scope, the list with search and counts, status changes along
 * the fixed transitions, notes, and entering a booking by hand.
 */
class BookingsApiTest extends BookingsTestCase
{
    private const URL = '/api/aanmeldingen';

    private function office(): User
    {
        return User::factory()->role(Role::Office)->create();
    }

    public function test_rights_and_the_scope_of_a_trip_leader(): void
    {
        $guide = $this->guide();
        $own = $this->trip('Eigen reis', '2027-05-01', ['guide_id' => $guide->id]);
        $other = $this->trip('Andere reis');
        $ownBooking = $this->booking($own);
        $otherBooking = $this->booking($other);

        $this->withHeaders(self::SPA_ORIGIN)->getJson(self::URL)->assertUnauthorized();
        foreach ([Role::Editor, Role::Accounting] as $role) {
            $this->actingAs(User::factory()->role($role)->create())->withHeaders(self::SPA_ORIGIN)->getJson(self::URL)->assertForbidden();
        }

        $leader = User::factory()->role(Role::TripLeader)->create();
        $as = $this->actingAs($leader)->withHeaders(self::SPA_ORIGIN);
        $as->getJson(self::URL)->assertOk()->assertJsonPath('total', 0);
        $leader->guide_id = $guide->id;
        $leader->save();
        $as->getJson(self::URL)->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $ownBooking->id);
        // A trip leader gets no office data: no history with internal notes, no costs, no payment choice.
        $as->getJson(self::URL.'/'.$ownBooking->id)->assertOk()->assertJsonPath('data.can_edit', false)
            ->assertJsonPath('data.internal', false)->assertJsonPath('data.events', [])->assertJsonPath('data.charges', [])
            ->assertJsonPath('data.payment_choice', '')->assertJsonPath('data.cancel_reason', null);
        $as->getJson(self::URL.'/'.$otherBooking->id)->assertNotFound();
        // Changing needs the right for all trips.
        $as->postJson(self::URL.'/'.$ownBooking->id.'/status', ['from' => 'nieuw', 'to' => 'bevestigd'])->assertForbidden();
        $as->postJson(self::URL.'/'.$ownBooking->id.'/notities', ['note' => 'x'])->assertForbidden();
        $as->postJson(self::URL, $this->body($own))->assertForbidden();
        $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'/'.fake()->uuid())->assertNotFound();
    }

    public function test_the_trip_filter_only_offers_departures_with_bookings_in_scope(): void
    {
        $guide = $this->guide();
        $own = $this->trip('Eigen reis', '2099-05-01', ['guide_id' => $guide->id]);
        $sooner = $this->trip('Eerdere reis', '2098-05-01');
        $past = $this->trip('Voorbije reis', '2020-05-01');
        $this->trip('Zonder aanmelding');
        foreach ([$own, $sooner, $past] as $trip) {
            $this->booking($trip);
        }

        $url = self::URL.'/vertrekken';
        $this->withHeaders(self::SPA_ORIGIN)->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->role(Role::Editor)->create())->withHeaders(self::SPA_ORIGIN)->getJson($url)->assertForbidden();
        $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)->getJson($url)->assertOk()
            ->assertJsonPath('items.*.title', ['Eerdere reis', 'Eigen reis', 'Voorbije reis']);

        $leader = User::factory()->role(Role::TripLeader)->create();
        $leader->guide_id = $guide->id;
        $leader->save();
        $this->actingAs($leader)->withHeaders(self::SPA_ORIGIN)->getJson($url)->assertOk()->assertJsonPath('items.*.title', ['Eigen reis']);
    }

    public function test_the_list_searches_filters_and_counts(): void
    {
        $trip = $this->trip();
        $anne = $this->person();
        $pieter = $this->person(['first_names' => 'Pieter', 'call_name' => '', 'last_name' => 'Bakker', 'email' => 'pieter@example.com', 'city' => 'Ede']);
        $annes = $this->booking($trip, $anne, BookingStatus::Confirmed);
        $this->booking($trip, $pieter);
        $this->booking($this->trip('Schotland'), $pieter, BookingStatus::Cancelled);
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);

        $all = $as->getJson(self::URL)->assertOk()->assertJsonPath('total', 3)->assertJsonFragment(['value' => 'geannuleerd', 'label' => BookingStatus::Cancelled->label(), 'total' => 1]);
        ApiContract::assertMatches($all, 'bookings.index');
        $as->getJson(self::URL.'?zoek=vries')->assertJsonPath('total', 1)->assertJsonPath('items.0.person.name', 'Anne de Vries');
        $as->getJson(self::URL.'?zoek='.strtolower($annes->reference))->assertJsonPath('total', 1);
        $as->getJson(self::URL.'?status=nieuw')->assertJsonPath('total', 1)->assertJsonPath('items.0.person.name', 'Pieter Bakker');
        $as->getJson(self::URL.'?reis='.$trip->id)->assertJsonPath('total', 2)->assertJsonPath('items.0.trip.title', 'Noorwegen');
        $this->assertStringNotContainsString('identity_data', (string) $all->getContent());
    }

    public function test_status_changes_follow_the_transitions(): void
    {
        $booking = $this->booking($this->trip());
        $office = $this->office();
        $as = $this->actingAs($office)->withHeaders(self::SPA_ORIGIN);
        $url = self::URL.'/'.$booking->id.'/status';

        $as->postJson($url, ['from' => 'nieuw', 'to' => 'betaald'])->assertUnprocessable()->assertJsonValidationErrors('to');
        $as->postJson($url, ['from' => 'bevestigd', 'to' => 'betaald'])->assertStatus(409);
        $as->postJson($url, ['from' => 'nieuw', 'to' => 'bevestigd'])->assertOk()
            ->assertJsonPath('data.status', 'bevestigd')->assertJsonPath('data.next_statuses.0.value', 'aanbetaald');
        $as->postJson($url, ['from' => 'bevestigd', 'to' => 'geannuleerd'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $as->postJson($url, ['from' => 'bevestigd', 'to' => 'geannuleerd', 'note' => 'Ziek'])->assertOk()
            ->assertJsonPath('data.cancel_reason', 'Ziek')->assertJsonPath('data.next_statuses', []);

        $fresh = Booking::query()->findOrFail($booking->id);
        $this->assertNotNull($fresh->confirmed_at);
        $this->assertNotNull($fresh->cancelled_at);
        $this->assertSame(2, $fresh->events()->count());
        $entry = AuditEntry::query()->where('action', 'booking.status_changed')->orderBy('occurred_at')->firstOrFail();
        $this->assertEquals(['from' => 'nieuw', 'to' => 'bevestigd'], $entry->metadata);
        $this->assertSame(0, AuditEntry::query()->where('metadata', 'like', '%Ziek%')->count());
    }

    public function test_a_note_goes_into_the_history_with_the_name_of_the_user(): void
    {
        $booking = $this->booking($this->trip());
        $office = User::factory()->role(Role::Office)->create(['name' => 'Kantoor Een']);
        $as = $this->actingAs($office)->withHeaders(self::SPA_ORIGIN);

        $as->postJson(self::URL.'/'.$booking->id.'/notities', ['note' => ''])->assertUnprocessable();
        $as->postJson(self::URL.'/'.$booking->id.'/notities', ['note' => 'Teruggebeld'])->assertOk()
            ->assertJsonPath('data.events.0.note', 'Teruggebeld')->assertJsonPath('data.events.0.actor_name', 'Kantoor Een')
            ->assertJsonPath('data.events.0.to_status', 'nieuw');
    }

    public function test_office_enters_a_booking_by_hand(): void
    {
        $trip = $this->trip('Noorwegen', '2027-07-01', ['price_cents' => 129500, 'deposit_cents' => 30000]);
        $office = $this->office();

        $response = $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, $this->body($trip, [
            'particulars' => 'Notenallergie', 'consent_health' => true,
            // Office has no right on religion: the church is ignored, even with consent.
            'church' => 'PKN', 'consent_religion' => true,
        ]))->assertCreated();
        ApiContract::assertMatches($response, 'bookings.show');

        $response->assertJsonPath('data.status', 'nieuw')->assertJsonPath('data.source', 'telefoon')
            ->assertJsonPath('data.price_cents', 129500)->assertJsonPath('data.deposit_cents', 30000)
            ->assertJsonPath('data.events.0.note', 'Handmatig ingevoerd (telefonisch): Belde zelf');
        $response->assertJsonPath('data.reference', fn (string $reference): bool => preg_match('/^AV-\d{4}-[0-9A-F]{8}$/', $reference) === 1)
            ->assertJsonPath('data.charges.0.amount_cents', 129500)->assertJsonPath('data.charges.1.amount_cents', 500)
            ->assertJsonPath('data.charges.2.amount_cents', 1500);

        $person = Person::query()->where('email', 'anne@example.com')->sole();
        $this->assertSame('8011AB', $person->postal_code);
        $this->assertSame('1990-02-03', $person->block(PersonBlock::Identity)['birth_date']);
        $this->assertSame(['particulars' => 'Notenallergie'], $person->block(PersonBlock::Health));
        $this->assertFalse($person->hasBlock(PersonBlock::Religion));
        $this->assertEqualsCanonicalizing(['voorwaarden', 'art9_gezondheid'],
            Consent::query()->where('person_id', $person->id)->get(['kind'])->map(fn (Consent $consent): string => $consent->kind->value)->all());
        $this->assertSame(1, AuditEntry::query()->where('action', 'booking.created_manually')->count());
    }

    public function test_entering_refuses_a_double_a_full_trip_and_missing_consents(): void
    {
        $trip = $this->trip('Noorwegen', '2027-07-01', ['capacity' => 2]);
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);

        $as->postJson(self::URL, $this->body($trip, ['particulars' => 'Astma']))->assertUnprocessable()->assertJsonValidationErrors('consent_health');
        $as->postJson(self::URL, $this->body($trip, ['consent' => false]))->assertUnprocessable()->assertJsonValidationErrors('consent');
        $as->postJson(self::URL, $this->body($trip, ['trip_id' => fake()->uuid()]))->assertUnprocessable()->assertJsonValidationErrors('trip_id');
        $as->postJson(self::URL, $this->body($trip))->assertCreated();
        $as->postJson(self::URL, $this->body($trip, ['email' => 'ANNE@example.com']))->assertStatus(409)->assertJsonStructure(['existing']);
        $as->postJson(self::URL, $this->body($trip, ['allow_existing' => true]))->assertCreated();
        $as->postJson(self::URL, $this->body($trip, ['email' => 'derde@example.com']))->assertStatus(409)
            ->assertJsonPath('message', 'Deze reis is volgeboekt.');
        $this->assertSame(2, Booking::query()->count());
    }

    public function test_a_minor_needs_a_parent_or_guardian(): void
    {
        $trip = $this->trip();
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);
        $minor = ['birth_date' => now()->subYears(14)->format('Y-m-d')];

        $as->postJson(self::URL, $this->body($trip, $minor))->assertUnprocessable()
            ->assertJsonValidationErrors(['guardian_name', 'guardian_relation', 'guardian_email', 'consent_guardian']);
        $as->postJson(self::URL, $this->body($trip, $minor + [
            'guardian_name' => 'Kees de Vries', 'guardian_relation' => 'ouder', 'guardian_email' => 'kees@example.com', 'consent_guardian' => true,
        ]))->assertCreated();

        $person = Person::query()->where('email', 'anne@example.com')->sole();
        $this->assertSame('Kees de Vries', $person->block(PersonBlock::Guardian)['guardian_name']);
        $this->assertSame(['ouder_voogd'], Consent::query()->where('person_id', $person->id)->distinct()->pluck('given_by')->all());
    }

    public function test_an_adult_never_keeps_guardian_fields(): void
    {
        $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, $this->body($this->trip(), [
            'guardian_name' => 'Kees', 'guardian_relation' => 'ouder', 'guardian_email' => 'kees@example.com',
        ]))->assertCreated();

        $this->assertFalse(Person::query()->where('email', 'anne@example.com')->sole()->hasBlock(PersonBlock::Guardian));
    }
}
