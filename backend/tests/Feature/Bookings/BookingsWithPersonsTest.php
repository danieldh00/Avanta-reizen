<?php

namespace Tests\Feature\Bookings;

use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Bookings\ChargeKind;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Payments\Payment;
use App\Domains\Payments\PaymentMethod;
use App\Domains\Persons\OngoingBookings;
use App\Domains\Persons\Person;
use App\Domains\Persons\PersonBlock;
use App\Domains\Persons\PersonErased;
use App\Domains\Persons\PersonErasure;
use App\Domains\Traveller\CustomerAccount;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bookings and the actions on persons: merging moves bookings, erasing anonymises them, an ongoing booking needs the
 * extra choice when erasing, and the inspection export holds the bookings.
 */
class BookingsWithPersonsTest extends BookingsTestCase
{
    public function test_merging_moves_the_bookings_of_the_duplicate(): void
    {
        $original = $this->person();
        $duplicate = $this->person(['email' => 'dubbel@example.com']);
        $duplicate->duplicate_of = $original->id;
        $duplicate->save();
        $booking = $this->booking($this->trip(), $duplicate);

        $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/deelnemers/'.$duplicate->id.'/samenvoegen', ['with' => $original->id, 'fields' => [], 'blocks' => []])
            ->assertOk();

        $this->assertSame($original->id, Booking::query()->findOrFail($booking->id)->person_id);
    }

    public function test_erasing_anonymises_the_bookings_and_respects_ongoing_trips(): void
    {
        $person = $this->person();
        $past = $this->booking($this->trip('Oud', now()->subYear()->format('Y-m-d')), $person);
        $past->travel_with = 'Kees';
        $past->save();
        $past->events()->create(['to_status' => BookingStatus::New, 'note' => 'Belde met Kees']);
        $coming = $this->booking($this->trip('Nieuw', now()->addMonth()->format('Y-m-d')), $person);
        $office = User::factory()->role(Role::Office)->create();
        $as = $this->actingAs($office)->withHeaders(self::SPA_ORIGIN);

        $this->assertTrue(app(OngoingBookings::class)->exist($person->id));
        $as->postJson('/api/deelnemers/'.$person->id.'/wissen', ['confirmation' => 'WISSEN'])
            ->assertUnprocessable()->assertJsonValidationErrors('ongoing');
        // A cancelled booking does not count as ongoing.
        $coming->status = BookingStatus::Cancelled;
        $coming->save();
        $this->assertFalse(app(OngoingBookings::class)->exist($person->id));
        $as->postJson('/api/deelnemers/'.$person->id.'/wissen', ['confirmation' => 'WISSEN'])->assertOk();

        $fresh = Booking::query()->findOrFail($past->id);
        $this->assertNotNull($fresh->anonymized_at);
        $this->assertSame('', $fresh->travel_with);
        $this->assertSame([''], $fresh->events()->pluck('note')->all());
        $as->postJson('/api/aanmeldingen/'.$past->id.'/notities', ['note' => 'x'])->assertStatus(409);
    }

    public function test_the_inspection_export_lists_the_bookings(): void
    {
        $person = $this->person();
        $booking = $this->booking($this->trip('Noorwegen', '2027-07-01', ['trip_code' => 'NO27']), $person);

        $response = $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN)
            ->get('/api/deelnemers/'.$person->id.'/inzage.xlsx')->assertOk();

        $rows = $this->sheet($response, 'Aanmeldingen');
        $this->assertSame('Referentie', $rows[0][0]);
        $this->assertSame([$booking->reference, 'Noorwegen', 'NO27', '2027-07-01', 'Nieuw'], array_slice($rows[1], 0, 5));
    }

    public function test_a_trip_with_bookings_stays_and_a_deleted_trip_leaves_a_redirect(): void
    {
        $trip = $this->trip();
        // A cancelled booking counts too: it is part of the administration.
        $booking = $this->booking($trip, status: BookingStatus::Cancelled);
        $as = $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN);

        $as->deleteJson('/api/reizen/'.$trip->id)->assertUnprocessable()->assertJsonValidationErrors(['trip']);
        $this->assertDatabaseHas('trips', ['id' => $trip->id]);

        $booking->delete();
        $as->deleteJson('/api/reizen/'.$trip->id)->assertNoContent();
        $this->assertDatabaseHas('redirects', ['from_path' => '/reis/'.$trip->slug.'/', 'to_url' => '/reis/']);
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return list<array<int, mixed>>
     */
    private function sheet(TestResponse $response, string $name): array
    {
        $file = $response->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $file);
        $reader = new Reader;
        $reader->open($file->getFile()->getPathname());
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            if ($sheet->getName() === $name) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->toArray();
                }
            }
        }
        $reader->close();

        return $rows;
    }

    private function payment(Booking $booking, string $note): Payment
    {
        return Payment::query()->create(['booking_id' => $booking->id, 'amount_cents' => 25000, 'method' => PaymentMethod::Bank, 'received_on' => '2026-05-01', 'note' => $note]);
    }

    private function account(string $email): void
    {
        (new CustomerAccount(['email' => $email, 'password' => 'een-lang-wachtwoord']))->save();
    }

    public function test_erasing_clears_payment_notes_and_removes_the_traveller_account(): void
    {
        $person = $this->person(['email' => 'piet@example.com']);
        $payment = $this->payment($this->booking($this->trip('Oud', '2025-01-01'), $person), 'Overgemaakt door Piet');
        $other = $this->payment($this->booking($this->trip('Oud', '2025-02-01')), 'Contant op kantoor');
        $this->account('piet@example.com');
        $this->account('ander@example.com');
        $erasure = $this->app->make(PersonErasure::class);

        // The retention round leaves an account to its own rule.
        PersonErased::dispatch($person->id, 'piet@example.com', false);
        $this->assertSame(2, CustomerAccount::query()->count());
        $erasure->erase($person);

        $this->assertSame(['', 25000], [$payment->refresh()->note, $payment->amount_cents]);
        $this->assertSame('Contant op kantoor', $other->refresh()->note);
        $this->assertSame(['ander@example.com'], CustomerAccount::query()->pluck('email')->all());
    }

    public function test_an_account_shared_with_another_known_person_stays(): void
    {
        $person = $this->person(['email' => 'familie@example.com']);
        $sister = $this->person(['email' => 'familie@example.com', 'first_names' => 'Lies']);
        $this->account('familie@example.com');
        $erasure = $this->app->make(PersonErasure::class);

        $erasure->erase($person);
        $this->assertSame(1, CustomerAccount::query()->count());
        $erasure->erase($sister);
        $this->assertSame(0, CustomerAccount::query()->count());
    }

    public function test_erasing_with_an_ongoing_trip_cancels_the_booking_and_frees_the_place(): void
    {
        $trip = $this->trip('Vol', now()->addMonth()->format('Y-m-d'), ['capacity' => 1]);
        $person = $this->person(['email' => 'weg@example.com']);
        $booking = $this->booking($trip, $person, BookingStatus::Confirmed);
        $past = $this->booking($this->trip('Oud', '2025-01-01'), $person, BookingStatus::Paid);
        $as = $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN);
        $as->postJson('/api/aanmeldingen', $this->body($trip))->assertStatus(409);

        $as->postJson('/api/deelnemers/'.$person->id.'/wissen', ['confirmation' => 'WISSEN', 'ongoing' => true])->assertOk();

        $booking->refresh();
        $this->assertSame(BookingStatus::Cancelled, $booking->status);
        $this->assertNotNull($booking->cancelled_at);
        $this->assertSame(BookingStatus::Confirmed, $booking->events()->sole()->from_status);
        $this->assertSame(BookingStatus::Paid, $past->refresh()->status);
        $as->getJson('/api/aanmeldingen/reizen')->assertOk()->assertJsonPath('items.0.places_left', 1);
        $as->postJson('/api/aanmeldingen', $this->body($trip))->assertCreated();
    }

    public function test_the_inspection_export_holds_payments_and_the_traveller_account(): void
    {
        $person = $this->person(['email' => 'piet@example.com']);
        $booking = $this->booking($this->trip(), $person);
        $booking->charges()->create(['kind' => ChargeKind::TripPrice, 'amount_cents' => 80000, 'description' => 'Vroegboek']);
        $this->payment($booking, 'Overgemaakt door Piet');
        $this->account('piet@example.com');

        $response = $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN)
            ->get('/api/deelnemers/'.$person->id.'/inzage.xlsx')->assertOk();

        $payments = $this->sheet($response, 'Betalingen');
        $this->assertSame(['Bedrag', 'Betaling'], array_column(array_slice($payments, 1), 1));
        $this->assertEquals([$booking->reference, 'Betaling', '01-05-2026', 250, PaymentMethod::Bank->label(), 'Overgemaakt door Piet'], $payments[2]);
        $this->assertSame('Vroegboek', $payments[1][5]);
        $this->assertSame(['Reizigersaccount', 'piet@example.com'], $this->sheet($response, 'Reizigersaccount')[1]);
    }

    public function test_the_guardian_goes_when_the_participant_books_again_from_16(): void
    {
        $person = $this->person([
            'gender' => 'vrouw', 'street' => 'Kerkstraat 1', 'postal_code' => '8011AB', 'occupation' => 'Scholier',
        ], ['identity_data' => ['birth_date' => now()->subYears(17)->format('Y-m-d')], 'guardian_data' => ['guardian_name' => 'Kees']]);

        $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/aanmeldingen', $this->body($this->trip(), ['birth_date' => $person->birthDate(), 'occupation' => 'Scholier']))->assertCreated();

        $this->assertSame(1, Person::query()->count());
        $this->assertFalse($person->refresh()->hasBlock(PersonBlock::Guardian));
    }

    public function test_the_merge_screen_names_the_trips_both_are_booked_on(): void
    {
        $original = $this->person();
        $duplicate = $this->person(['email' => 'dubbel@example.com']);
        $duplicate->duplicate_of = $original->id;
        $duplicate->save();
        $shared = $this->trip('Samen');
        $first = $this->booking($shared, $original);
        $second = $this->booking($shared, $duplicate);
        $cancelled = $this->trip('Geannuleerd', '2027-08-01');
        $this->booking($cancelled, $original);
        $this->booking($cancelled, $duplicate, BookingStatus::Cancelled);
        $this->booking($this->trip('Alleen', '2027-09-01'), $duplicate);

        $trips = $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN)
            ->getJson('/api/deelnemers/'.$duplicate->id.'/samenvoegen')->assertOk()->json('data.same_trips');

        $this->assertIsArray($trips);
        $this->assertIsArray($trips[0]);
        $this->assertIsArray($trips[0]['bookings']);
        $this->assertSame(['Samen'], array_column($trips, 'title'));
        $this->assertEqualsCanonicalizing([$first->id, $second->id], array_column($trips[0]['bookings'], 'id'));
    }
}
