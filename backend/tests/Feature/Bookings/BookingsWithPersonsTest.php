<?php

namespace Tests\Feature\Bookings;

use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Persons\OngoingBookings;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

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

        $file = $response->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $file);
        $reader = new Reader;
        $reader->open($file->getFile()->getPathname());
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            if ($sheet->getName() === 'Aanmeldingen') {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->toArray();
                }
            }
        }
        $reader->close();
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
}
