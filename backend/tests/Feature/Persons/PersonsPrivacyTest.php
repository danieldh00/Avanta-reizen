<?php

namespace Tests\Feature\Persons;

use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Persons\ConsentKind;
use App\Domains\Persons\InspectionSheets;
use App\Domains\Persons\OngoingBookings;
use App\Domains\Persons\Person;
use App\Domains\Persons\PersonBlock;
use App\Domains\Persons\PersonErased;
use App\Domains\Persons\PersonErasure;
use App\Domains\Persons\PersonInspectionWorkbook;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requests under the GDPR: the inspection export (.xlsx, blocks only with their right, audited, limited) and erasure
 * (typed confirmation, ongoing bookings, anonymised fields, nothing writable afterwards).
 */
class PersonsPrivacyTest extends PersonsTestCase
{
    private function filled(): Person
    {
        return $this->person(['street' => 'Kerkstraat 1'], [
            'identity_data' => ['birth_date' => '2001-02-03', 'document_number' => 'NX1234567'],
            'health_data' => ['particulars' => 'Notenallergie'],
            'special_data' => ['church' => 'PKN'],
        ], [ConsentKind::Health, ConsentKind::Religion]);
    }

    public function test_both_requests_need_the_right_avg(): void
    {
        $person = $this->filled();
        foreach ([Role::Accounting, Role::Editor, Role::TripLeader] as $role) {
            $user = User::factory()->role($role)->create();
            $this->actingAs($user)->withHeaders(self::SPA_ORIGIN)->get('/api/deelnemers/'.$person->id.'/inzage.xlsx')->assertForbidden();
            $this->actingAs($user)->withHeaders(self::SPA_ORIGIN)
                ->postJson('/api/deelnemers/'.$person->id.'/wissen', ['confirmation' => 'WISSEN'])->assertForbidden();
        }
        $office = User::factory()->role(Role::Office)->create();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->get('/api/deelnemers/'.fake()->uuid().'/inzage.xlsx')->assertNotFound();
        $this->assertNull(Person::query()->findOrFail($person->id)->anonymized_at);
    }

    public function test_the_export_holds_every_field_the_exporter_may_see(): void
    {
        $person = $this->filled();
        app(InspectionSheets::class)->register('Aanmeldingen', fn (Person $of): array => [['Referentie'], ['AV-'.substr($of->id, 0, 4)]]);
        $office = User::factory()->role(Role::Office)->create(['name' => 'Kantoor Een']);

        $response = $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->get('/api/deelnemers/'.$person->id.'/inzage.xlsx')->assertOk();

        $this->assertStringStartsWith('attachment; filename=inzage-deelnemer-'.substr($person->id, 0, 8), (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $sheets = $this->readWorkbook($response);
        $this->assertSame(['Persoon', 'Toestemmingen', 'Aanmeldingen', 'Betalingen', 'Reizigersaccount', 'Over deze export'], array_keys($sheets));
        $rows = array_column($sheets['Persoon'], 1, 0);
        $this->assertSame('Kerkstraat 1', $rows['Straat en huisnummer']);
        $this->assertSame('NX1234567', $rows['Documentnummer']);
        $this->assertSame('Notenallergie', $rows['Bijzonderheden']);
        // Office has no right on religion: the block is left out with a note, never silently.
        $this->assertSame(PersonInspectionWorkbook::NO_RIGHT, $rows[PersonBlock::Religion->label()]);
        $this->assertNotContains('PKN', $rows);
        $this->assertCount(3, $sheets['Toestemmingen']);
        $this->assertSame(['Referentie'], $sheets['Aanmeldingen'][0]);
        $this->assertSame('Kantoor Een', array_column($sheets['Over deze export'], 1, 0)['Gemaakt door']);

        $entry = AuditEntry::query()->where('action', 'person.inspection_exported')->sole();
        $this->assertSame(['blocks' => 'identiteit,gezondheid'], $entry->metadata);
    }

    public function test_the_export_is_limited_per_user(): void
    {
        $person = $this->person();
        $office = User::factory()->role(Role::Office)->create();
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->get('/api/deelnemers/'.$person->id.'/inzage.xlsx')->assertOk();
        }
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->get('/api/deelnemers/'.$person->id.'/inzage.xlsx')->assertTooManyRequests();
    }

    public function test_erasing_needs_the_typed_confirmation(): void
    {
        $person = $this->filled();
        $office = User::factory()->role(Role::Office)->create();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/deelnemers/'.$person->id.'/wissen', ['confirmation' => 'wissen?'])
            ->assertUnprocessable()->assertJsonValidationErrors('confirmation');
        $this->assertNull(Person::query()->findOrFail($person->id)->anonymized_at);
    }

    public function test_erasing_wipes_the_person_and_unmarks_duplicates(): void
    {
        Event::fake([PersonErased::class]);
        $person = $this->filled();
        $duplicate = $this->person(['email' => 'dubbel@example.com']);
        $duplicate->duplicate_of = $person->id;
        $duplicate->save();
        $office = User::factory()->role(Role::Office)->create();

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/deelnemers/'.$person->id.'/wissen', ['confirmation' => ' WISSEN '])
            ->assertOk()->assertJsonPath('data.last_name', PersonErasure::ANONYMISED_NAME)->assertJsonPath('data.can_edit', false);

        $erased = Person::query()->findOrFail($person->id);
        $this->assertNotNull($erased->anonymized_at);
        foreach (Person::PLAIN_FIELDS as $name) {
            $this->assertSame($name === 'last_name' ? PersonErasure::ANONYMISED_NAME : '', $erased->plain($name), $name);
        }
        foreach (PersonBlock::cases() as $block) {
            $this->assertFalse($erased->hasBlock($block), $block->value);
        }
        $this->assertSame('verwijderd:'.$person->id, $erased->match_key);
        $this->assertNull(Person::query()->findOrFail($duplicate->id)->duplicate_of);
        Event::assertDispatched(PersonErased::class, fn (PersonErased $event): bool => $event->personId === $person->id && $event->formerEmail === 'anne@example.com');
        $this->assertSame(1, AuditEntry::query()->where('action', 'person.erased')->count());

        // A second request changes nothing and is not audited again; writes to the erased person are refused.
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/deelnemers/'.$person->id.'/wissen', ['confirmation' => 'WISSEN'])->assertOk();
        $this->assertSame(1, AuditEntry::query()->where('action', 'person.erased')->count());
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/deelnemers/'.$person->id, ['first_names' => 'Anne', 'last_name' => 'X', 'email' => 'a@example.com'])->assertStatus(409);
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)
            ->putJson('/api/deelnemers/'.$person->id.'/blokken/noodnummer', ['fields' => ['emergency_phone' => '112']])->assertStatus(409);
    }

    public function test_an_ongoing_booking_needs_an_explicit_choice(): void
    {
        $person = $this->filled();
        $this->app->instance(OngoingBookings::class, new class implements OngoingBookings
        {
            public function exist(string $personId): bool
            {
                return true;
            }
        });
        $office = User::factory()->role(Role::Office)->create();

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/deelnemers/'.$person->id.'/wissen', ['confirmation' => 'WISSEN'])
            ->assertUnprocessable()->assertJsonValidationErrors('ongoing');
        $this->assertNull(Person::query()->findOrFail($person->id)->anonymized_at);

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/deelnemers/'.$person->id.'/wissen', ['confirmation' => 'WISSEN', 'ongoing' => true])->assertOk();
        $this->assertNotNull(Person::query()->findOrFail($person->id)->anonymized_at);
    }

    public function test_an_erased_person_cannot_be_merged(): void
    {
        $original = $this->person();
        $duplicate = $this->person(['email' => 'dubbel@example.com']);
        $duplicate->duplicate_of = $original->id;
        $duplicate->save();
        app(PersonErasure::class)->erase($original);
        // Erasing unmarks duplicates; mark again to try the merge anyway.
        Person::query()->whereKey($duplicate->id)->update(['duplicate_of' => $original->id]);

        $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/deelnemers/'.$duplicate->id.'/samenvoegen', ['with' => $original->id, 'fields' => [], 'blocks' => []])
            ->assertStatus(409);
        $this->assertNotNull(Person::query()->find($duplicate->id));
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array<string, list<array<int, mixed>>>
     */
    private function readWorkbook(TestResponse $response): array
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
}
