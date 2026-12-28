<?php

namespace Tests\Feature\Persons;

use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Persons\ConsentKind;
use App\Domains\Persons\Person;
use App\Domains\Persons\PersonBlock;
use Illuminate\Support\Facades\DB;

/**
 * Participants over the API: rights per route and per block, no sealed data in list or detail, audited viewing,
 * changes, art. 9 consent rules and withdrawal.
 */
class PersonsApiTest extends PersonsTestCase
{
    private function office(): User
    {
        return User::factory()->role(Role::Office)->create();
    }

    public function test_every_route_needs_a_session(): void
    {
        $person = $this->person();
        $this->withHeaders(self::SPA_ORIGIN)->getJson('/api/deelnemers')->assertUnauthorized();
        $this->withHeaders(self::SPA_ORIGIN)->getJson('/api/deelnemers/'.$person->id)->assertUnauthorized();
        $this->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$person->id.'/blokken/gezondheid/inzien')->assertUnauthorized();
        $this->withHeaders(self::SPA_ORIGIN)->patchJson('/api/deelnemers/'.$person->id, ['city' => 'x'])->assertUnauthorized();
    }

    public function test_roles_without_the_right_for_all_persons_get_403(): void
    {
        $person = $this->person();
        foreach ([Role::Editor, Role::TripLeader] as $role) {
            $user = User::factory()->role($role)->create();
            $this->actingAs($user)->withHeaders(self::SPA_ORIGIN)->getJson('/api/deelnemers')->assertForbidden();
            $this->actingAs($user)->withHeaders(self::SPA_ORIGIN)->getJson('/api/deelnemers/'.$person->id)->assertForbidden();
        }
        // Accounting sees participants but may not change them or see special data.
        $accounting = User::factory()->role(Role::Accounting)->create();
        $this->actingAs($accounting)->withHeaders(self::SPA_ORIGIN)->getJson('/api/deelnemers/'.$person->id)->assertOk();
        $this->actingAs($accounting)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/deelnemers/'.$person->id, ['city' => 'x'])->assertForbidden();
        $this->actingAs($accounting)->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$person->id.'/blokken/identiteit/inzien')->assertForbidden();
    }

    public function test_unknown_ids_and_blocks_give_404(): void
    {
        $office = $this->office();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson('/api/deelnemers/'.fake()->uuid())->assertNotFound();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson('/api/deelnemers/123')->assertNotFound();
        $person = $this->person();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$person->id.'/blokken/onbekend/inzien')->assertNotFound();
    }

    public function test_the_list_searches_and_never_holds_sealed_data(): void
    {
        $this->person(blocks: ['health_data' => ['particulars' => 'Notenallergie']], consents: [ConsentKind::Health]);
        $this->person(['first_names' => 'Pieter', 'call_name' => '', 'last_name' => 'Bakker', 'email' => 'pieter@example.com', 'city' => 'Ede']);

        $response = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)->getJson('/api/deelnemers?zoek=bakker%20ede')->assertOk();
        $response->assertJsonPath('total', 1)->assertJsonPath('items.0.name', 'Pieter Bakker');

        $all = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)->getJson('/api/deelnemers')->assertOk();
        $all->assertJsonPath('total', 2)->assertJsonPath('items.0.last_name', 'Bakker');
        $this->assertStringNotContainsString('Notenallergie', (string) $all->getContent());
        $this->assertStringNotContainsString('v2.', (string) $all->getContent());
        $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)->getJson('/api/deelnemers?zoek=100%25')->assertJsonPath('total', 0);
    }

    public function test_the_duplicate_filter(): void
    {
        $first = $this->person();
        $second = $this->person(['first_names' => 'Anne']);
        $second->duplicate_of = $first->id;
        $second->save();

        $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)->getJson('/api/deelnemers?dubbel=1')
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('duplicates', 1)->assertJsonPath('items.0.duplicate_of', $first->id);
    }

    public function test_the_detail_shows_blocks_and_rights_but_no_contents(): void
    {
        $person = $this->person(blocks: ['special_data' => ['church' => 'PKN']], consents: [ConsentKind::Religion, ConsentKind::Terms]);

        $response = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)->getJson('/api/deelnemers/'.$person->id)->assertOk();
        $this->assertStringNotContainsString('PKN', (string) $response->getContent());
        $response->assertJsonPath('data.name', 'Anne de Vries')
            ->assertJsonPath('data.can_edit', true)
            ->assertJsonPath('data.blocks.1.slug', 'religie')
            ->assertJsonPath('data.blocks.1.filled', true)
            // Office has no right to see the church (only the administrator has gegevens.religie).
            ->assertJsonPath('data.blocks.1.can_view', false)
            ->assertJsonPath('data.blocks.1.consent_active', true)
            ->assertJsonPath('data.blocks.2.filled', false)
            ->assertJsonCount(2, 'data.consents');
    }

    public function test_viewing_a_block_needs_its_right_and_is_audited(): void
    {
        $person = $this->person(blocks: ['special_data' => ['church' => 'PKN'], 'identity_data' => ['birth_date' => '2001-02-03']], consents: [ConsentKind::Religion]);
        $office = $this->office();

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$person->id.'/blokken/religie/inzien')->assertForbidden();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$person->id.'/blokken/identiteit/inzien')
            ->assertOk()
            ->assertJsonPath('data.fields.birth_date', '2001-02-03')
            ->assertJsonPath('data.fields.document_number', '');

        $admin = User::factory()->role(Role::Administrator)->create();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$person->id.'/blokken/religie/inzien')
            ->assertOk()->assertJsonPath('data.fields.church', 'PKN');

        $entries = AuditEntry::query()->where('action', 'person.block_viewed')->where('subject_id', $person->id)->get();
        $this->assertCount(2, $entries);
        $this->assertSame(['block' => 'identiteit'], $entries->firstWhere('actor_id', $office->id)?->metadata);
        $this->assertStringNotContainsString('PKN', (string) json_encode($entries->toArray()));
    }

    public function test_office_changes_name_and_contact(): void
    {
        $person = $this->person(blocks: ['identity_data' => ['birth_date' => '2001-02-03']]);
        $before = $person->match_key;
        $office = $this->office();

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/deelnemers/'.$person->id, ['email' => 'Anne.Nieuw@Example.com', 'postal_code' => '8011 ab', 'call_name' => null])
            ->assertOk()
            ->assertJsonPath('data.email', 'anne.nieuw@example.com')
            ->assertJsonPath('data.postal_code', '8011 AB')
            ->assertJsonPath('data.call_name', '')
            ->assertJsonPath('data.city', 'Zwolle');

        $person->refresh();
        $this->assertNotSame($before, $person->match_key);
        $entry = AuditEntry::query()->where('action', 'person.updated')->sole();
        $this->assertSame(['fields' => 'call_name,email,postal_code'], $entry->metadata);

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/deelnemers/'.$person->id, ['last_name' => '', 'email' => 'geen-adres'])
            ->assertUnprocessable()->assertJsonValidationErrors(['last_name', 'email']);
    }

    public function test_changing_a_block_needs_its_right_and_art9_consent(): void
    {
        $person = $this->person();
        $office = $this->office();
        $admin = User::factory()->role(Role::Administrator)->create();

        // Office lacks gegevens.religie.
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->putJson('/api/deelnemers/'.$person->id.'/blokken/religie', ['fields' => ['church' => 'PKN']])->assertForbidden();
        // No consent: refused.
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->putJson('/api/deelnemers/'.$person->id.'/blokken/religie', ['fields' => ['church' => 'PKN']])
            ->assertUnprocessable()->assertJsonValidationErrors(['fields']);
        // Unknown field and too long value.
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->putJson('/api/deelnemers/'.$person->id.'/blokken/noodnummer', ['fields' => ['church' => 'x']])->assertUnprocessable();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->putJson('/api/deelnemers/'.$person->id.'/blokken/identiteit', ['fields' => ['birth_date' => '03-02-2001']])
            ->assertUnprocessable()->assertJsonValidationErrors(['fields.birth_date']);

        // Blocks without consent rule.
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->putJson('/api/deelnemers/'.$person->id.'/blokken/noodnummer', ['fields' => ['emergency_phone' => '0201234567']])
            ->assertOk()->assertJsonPath('data.blocks.3.filled', true);
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->putJson('/api/deelnemers/'.$person->id.'/blokken/identiteit', ['fields' => ['birth_date' => '2001-02-03', 'document_type' => 'paspoort']])
            ->assertOk();

        $raw = DB::table('persons')->where('id', $person->id)->first(['identity_data', 'emergency_data']);
        $this->assertStringNotContainsString('0201234567', (string) json_encode($raw));
        $this->assertSame(['birth_date' => '2001-02-03', 'document_type' => 'paspoort'], Person::query()->findOrFail($person->id)->block(PersonBlock::Identity));
        $this->assertSame(2, AuditEntry::query()->where('action', 'person.block_updated')->count());

        // Emptying is always allowed.
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->putJson('/api/deelnemers/'.$person->id.'/blokken/noodnummer', ['fields' => ['emergency_phone' => '']])
            ->assertOk()->assertJsonPath('data.blocks.3.filled', false);
    }

    public function test_withdrawing_an_art9_consent_wipes_the_block(): void
    {
        $person = $this->person(blocks: ['health_data' => ['particulars' => 'Astma']], consents: [ConsentKind::Health, ConsentKind::Health, ConsentKind::Terms]);
        $health = $person->consents()->where('kind', 'art9_gezondheid')->firstOrFail();
        $terms = $person->consents()->where('kind', 'voorwaarden')->firstOrFail();
        $office = $this->office();

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$person->id.'/toestemmingen/'.$terms->id.'/intrekken')->assertNotFound();
        $other = $this->person(['email' => 'ander@example.com'], consents: [ConsentKind::Health]);
        $otherConsent = $other->consents()->firstOrFail();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$person->id.'/toestemmingen/'.$otherConsent->id.'/intrekken')->assertNotFound();

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$person->id.'/toestemmingen/'.$health->id.'/intrekken')
            ->assertOk()
            ->assertJsonPath('data.blocks.2.filled', false)
            ->assertJsonPath('data.blocks.2.consent_active', false);

        $this->assertNull(DB::table('persons')->where('id', $person->id)->value('health_data'));
        $this->assertSame(0, $person->consents()->where('kind', 'art9_gezondheid')->whereNull('withdrawn_at')->count());
        $this->assertNull($terms->fresh()?->withdrawn_at);
        $this->assertSame(['kind' => 'art9_gezondheid'], AuditEntry::query()->where('action', 'person.consent_withdrawn')->sole()->metadata);
        // A second time: nothing active any more.
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$person->id.'/toestemmingen/'.$health->id.'/intrekken')->assertNotFound();
    }

    public function test_after_a_withdrawal_the_block_cannot_be_filled_again(): void
    {
        $person = $this->person(blocks: ['health_data' => ['particulars' => 'Astma']], consents: [ConsentKind::Health]);
        $consent = $person->consents()->firstOrFail();
        $office = $this->office();

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$person->id.'/toestemmingen/'.$consent->id.'/intrekken')->assertOk();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->putJson('/api/deelnemers/'.$person->id.'/blokken/gezondheid', ['fields' => ['particulars' => 'Astma']])
            ->assertUnprocessable()->assertJsonValidationErrors(['fields']);
        $this->assertNull(DB::table('persons')->where('id', $person->id)->value('health_data'));
    }

    public function test_an_anonymized_person_cannot_be_changed(): void
    {
        $person = $this->person();
        $person->anonymized_at = now()->toImmutable();
        $person->save();

        $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)->patchJson('/api/deelnemers/'.$person->id, ['city' => 'Ede'])->assertStatus(409);
        $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)->getJson('/api/deelnemers/'.$person->id)->assertJsonPath('data.can_edit', false);
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function consentBody(array $overrides = []): array
    {
        return $overrides + ['kind' => 'art9_gezondheid', 'given_by' => 'deelnemer', 'given_via' => 'telefoon', 'given_on' => now('Europe/Amsterdam')->format('Y-m-d')];
    }

    public function test_office_records_a_consent_given_later_and_can_then_fill_the_block(): void
    {
        $person = $this->person();
        $url = '/api/deelnemers/'.$person->id;
        $as = $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN);
        $as->putJson($url.'/blokken/gezondheid', ['fields' => ['particulars' => 'Notenallergie']])->assertUnprocessable();

        $as->postJson($url.'/toestemmingen', $this->consentBody())->assertOk()
            ->assertJsonPath('data.consents.0.given_via', 'telefoon')->assertJsonPath('data.consents.0.withdrawable', true);
        $as->putJson($url.'/blokken/gezondheid', ['fields' => ['particulars' => 'Notenallergie']])->assertOk();

        $this->assertSame(['particulars' => 'Notenallergie'], $person->refresh()->block(PersonBlock::Health));
        $this->assertEquals(['kind' => 'art9_gezondheid', 'given_by' => 'deelnemer', 'via' => 'telefoon'],
            AuditEntry::query()->where('action', 'person.consent_recorded')->sole()->metadata);
        // One valid consent per kind.
        $as->postJson($url.'/toestemmingen', $this->consentBody())->assertStatus(409);
    }

    public function test_a_recorded_consent_is_checked(): void
    {
        $person = $this->person([], ['identity_data' => ['birth_date' => now()->subYears(12)->format('Y-m-d')]]);
        $url = '/api/deelnemers/'.$person->id.'/toestemmingen';
        $this->actingAs(User::factory()->role(Role::Accounting)->create())->withHeaders(self::SPA_ORIGIN)->postJson($url, $this->consentBody())->assertForbidden();
        $as = $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN);
        $as->postJson('/api/deelnemers/'.fake()->uuid().'/toestemmingen', $this->consentBody())->assertNotFound();
        $as->postJson($url, $this->consentBody(['kind' => 'voorwaarden']))->assertJsonValidationErrors('kind');
        $as->postJson($url, $this->consentBody(['given_via' => 'postduif']))->assertJsonValidationErrors('given_via');
        $as->postJson($url, $this->consentBody(['given_on' => now()->addDays(2)->format('Y-m-d')]))->assertJsonValidationErrors('given_on');
        $as->postJson($url, $this->consentBody())->assertJsonValidationErrors('given_by');
        $this->assertSame(0, $person->consents()->count());

        // A consent from before a withdrawal does not undo that withdrawal.
        $as->postJson($url, $this->consentBody(['given_by' => 'ouder_voogd']))->assertOk();
        $as->postJson($url.'/'.$person->consents()->sole()->id.'/intrekken')->assertOk();
        $as->postJson($url, $this->consentBody(['given_by' => 'ouder_voogd', 'given_on' => now()->subWeek()->format('Y-m-d')]))->assertJsonValidationErrors('given_on');
        $this->travel(1)->minutes();
        $as->postJson($url, $this->consentBody(['given_by' => 'ouder_voogd']))->assertOk();
    }
}
