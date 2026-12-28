<?php

namespace Tests\Feature\Persons;

use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Persons\Consent;
use App\Domains\Persons\ConsentKind;
use App\Domains\Persons\Person;
use App\Domains\Persons\PersonBlock;
use App\Domains\Persons\PersonsMerged;
use App\Domains\Persons\UnreadableBlock;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Merging a possible duplicate and removing the marking: rights, choices per field and block, consents moving along,
 * the 409 when the marking changed, and the audit without values.
 */
class PersonsMergeTest extends PersonsTestCase
{
    /**
     * @return array{Person, Person}
     */
    private function pair(): array
    {
        $original = $this->person(['city' => 'Zwolle', 'phone' => ''], [
            'identity_data' => ['birth_date' => '2001-02-03', 'nationality' => 'Nederlandse'],
        ]);
        $duplicate = $this->person(['first_names' => 'Johanna', 'city' => 'Kampen', 'phone' => '0381234567'], [
            'identity_data' => ['birth_date' => '2001-02-03', 'document_number' => 'NX1234567'],
            'health_data' => ['particulars' => 'Notenallergie'],
            'special_data' => ['church' => 'PKN'],
        ], [ConsentKind::Health, ConsentKind::Religion]);
        $duplicate->duplicate_of = $original->id;
        $duplicate->save();

        return [$original, $duplicate];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function body(Person $original, array $body = []): array
    {
        return $body + ['with' => $original->id, 'fields' => [], 'blocks' => []];
    }

    public function test_the_preview_shows_both_sides_without_sealed_content(): void
    {
        [$original, $duplicate] = $this->pair();
        $office = User::factory()->role(Role::Office)->create();

        $response = $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)
            ->getJson('/api/deelnemers/'.$duplicate->id.'/samenvoegen')->assertOk();

        $response->assertJsonPath('data.original.id', $original->id)
            ->assertJsonPath('data.duplicate.consents', 2)
            ->assertJsonFragment(['name' => 'city', 'original' => 'Zwolle', 'duplicate' => 'Kampen'])
            ->assertJsonFragment(['slug' => 'gezondheid', 'label' => PersonBlock::Health->label(), 'original_filled' => false, 'duplicate_filled' => true, 'differs' => false, 'consent_ended' => false, 'can_choose' => true])
            ->assertJsonFragment(['slug' => 'religie', 'label' => PersonBlock::Religion->label(), 'original_filled' => false, 'duplicate_filled' => true, 'differs' => false, 'consent_ended' => false, 'can_choose' => false]);
        $this->assertStringNotContainsString('Notenallergie', (string) $response->getContent());
        $this->assertStringNotContainsString('PKN', (string) $response->getContent());
        // A person that is no duplicate has nothing to merge.
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)
            ->getJson('/api/deelnemers/'.$original->id.'/samenvoegen')->assertNotFound();
    }

    public function test_merging_needs_the_right_to_change(): void
    {
        [$original, $duplicate] = $this->pair();
        $accounting = User::factory()->role(Role::Accounting)->create();
        $this->actingAs($accounting)->withHeaders(self::SPA_ORIGIN)
            ->getJson('/api/deelnemers/'.$duplicate->id.'/samenvoegen')->assertForbidden();
        $this->actingAs($accounting)->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/deelnemers/'.$duplicate->id.'/samenvoegen', $this->body($original))->assertForbidden();
        $this->actingAs($accounting)->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/deelnemers/'.$duplicate->id.'/niet-dubbel')->assertForbidden();
        $this->assertNotNull(Person::query()->find($duplicate->id));
    }

    public function test_merging_applies_the_choices_and_moves_the_consents(): void
    {
        Event::fake([PersonsMerged::class]);
        [$original, $duplicate] = $this->pair();
        $office = User::factory()->role(Role::Office)->create();

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$duplicate->id.'/samenvoegen', $this->body($original, [
            'fields' => ['city' => 'remove', 'first_names' => 'keep'],
            // Office has no right on religion: its choice is ignored and the block is filled.
            'blocks' => ['identiteit' => 'fill', 'gezondheid' => 'remove', 'religie' => 'keep'],
        ]))->assertOk()->assertJsonPath('data.id', $original->id);

        $this->assertNull(Person::query()->find($duplicate->id));
        $kept = Person::query()->findOrFail($original->id);
        $this->assertSame('Kampen', $kept->city);
        $this->assertSame('Johanna Maria', $kept->first_names);
        // An empty field of the person that stays takes the duplicate's value.
        $this->assertSame('0381234567', $kept->phone);
        $this->assertSame(['birth_date' => '2001-02-03', 'nationality' => 'Nederlandse', 'document_number' => 'NX1234567'], $kept->block(PersonBlock::Identity));
        $this->assertSame(['particulars' => 'Notenallergie'], $kept->block(PersonBlock::Health));
        $this->assertSame(['church' => 'PKN'], $kept->block(PersonBlock::Religion));
        $this->assertSame(2, Consent::query()->where('person_id', $original->id)->count());
        Event::assertDispatched(PersonsMerged::class, fn (PersonsMerged $event): bool => $event->keptId === $original->id && $event->removedId === $duplicate->id);

        $entry = AuditEntry::query()->where('action', 'person.merged')->sole();
        $this->assertSame($original->id, $entry->subject_id);
        $this->assertEquals(['removed' => $duplicate->id, 'blocks' => 'identiteit:fill,religie:fill,gezondheid:remove'], $entry->metadata);
    }

    public function test_keep_leaves_the_block_of_the_person_that_stays(): void
    {
        [$original, $duplicate] = $this->pair();
        $admin = User::factory()->role(Role::Administrator)->create();

        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$duplicate->id.'/samenvoegen', $this->body($original, [
            'blocks' => ['identiteit' => 'keep', 'religie' => 'keep'],
        ]))->assertOk();

        $kept = Person::query()->findOrFail($original->id);
        $this->assertSame(['birth_date' => '2001-02-03', 'nationality' => 'Nederlandse'], $kept->block(PersonBlock::Identity));
        $this->assertSame([], $kept->block(PersonBlock::Religion));
    }

    public function test_other_duplicates_of_the_removed_person_point_to_the_person_that_stays(): void
    {
        [$original, $duplicate] = $this->pair();
        $third = $this->person(['email' => 'derde@example.com']);
        $third->duplicate_of = $duplicate->id;
        $third->save();

        $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/deelnemers/'.$duplicate->id.'/samenvoegen', $this->body($original))->assertOk();

        $this->assertSame($original->id, Person::query()->findOrFail($third->id)->duplicate_of);
    }

    public function test_a_changed_marking_gives_409_and_merges_nothing(): void
    {
        [$original, $duplicate] = $this->pair();
        $other = $this->person(['email' => 'ander@example.com']);

        $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/deelnemers/'.$duplicate->id.'/samenvoegen', $this->body($other))->assertStatus(409);

        $this->assertNotNull(Person::query()->find($duplicate->id));
        $this->assertSame(0, AuditEntry::query()->where('action', 'person.merged')->count());
    }

    public function test_invalid_choices_give_422(): void
    {
        [$original, $duplicate] = $this->pair();
        $office = User::factory()->role(Role::Office)->create();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$duplicate->id.'/samenvoegen', $this->body($original, [
            'fields' => ['city' => 'both'],
        ]))->assertUnprocessable()->assertJsonValidationErrors('fields.city');
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$duplicate->id.'/samenvoegen', $this->body($original, [
            'blocks' => ['onbekend' => 'fill'],
        ]))->assertUnprocessable()->assertJsonValidationErrors('blocks');
    }

    public function test_not_a_duplicate_removes_the_marking_once(): void
    {
        [, $duplicate] = $this->pair();
        $office = User::factory()->role(Role::Office)->create();

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/deelnemers/'.$duplicate->id.'/niet-dubbel')->assertOk()->assertJsonPath('data.duplicate_of', null);
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/deelnemers/'.$duplicate->id.'/niet-dubbel')->assertNotFound();
        $this->assertSame(1, AuditEntry::query()->where('action', 'person.not_duplicate')->count());
    }

    /**
     * @param  array<string, array<string, string>>  $kept
     * @param  array<string, array<string, string>>  $removed
     * @return array{Person, Person}
     */
    private function pairWith(array $kept, array $removed): array
    {
        $original = $this->person([], $kept);
        $duplicate = $this->person([], $removed);
        $duplicate->duplicate_of = $original->id;
        $duplicate->save();

        return [$original, $duplicate];
    }

    /**
     * @param  array<string, string>  $blocks
     * @return TestResponse<Response>
     */
    private function merge(User $user, Person $original, Person $duplicate, array $blocks = []): TestResponse
    {
        return $this->actingAs($user)->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/deelnemers/'.$duplicate->id.'/samenvoegen', $this->body($original, ['blocks' => $blocks]));
    }

    public function test_a_block_that_differs_needs_a_choice_and_a_document_stays_whole(): void
    {
        $birth = ['birth_date' => '2001-02-03'];
        [$original, $duplicate] = $this->pairWith([
            'identity_data' => $birth + ['document_type' => 'paspoort', 'document_number' => 'OUD1'],
            'health_data' => ['particulars' => 'Geen'],
        ], [
            'identity_data' => $birth + ['document_type' => 'paspoort', 'document_number' => 'NIEUW2', 'document_valid_until' => '2035-01-01', 'nationality' => 'Nederlandse'],
            'health_data' => ['particulars' => 'Ernstige notenallergie'],
        ]);
        $office = User::factory()->role(Role::Office)->create();

        $preview = $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson('/api/deelnemers/'.$duplicate->id.'/samenvoegen')->assertOk();
        $this->assertSame(['identiteit', 'gezondheid'], array_column(array_filter((array) $preview->json('data.blocks'), fn (mixed $block): bool => is_array($block) && $block['differs'] === true), 'slug'));
        $this->assertStringNotContainsString('notenallergie', (string) $preview->getContent());

        $this->merge($office, $original, $duplicate)->assertUnprocessable()->assertJsonValidationErrors('blocks');
        $this->merge($office, $original, $duplicate, ['identiteit' => 'fill'])->assertUnprocessable();
        $this->assertNotNull(Person::query()->find($duplicate->id));

        $this->merge($office, $original, $duplicate, ['identiteit' => 'fill', 'gezondheid' => 'remove'])->assertOk();
        $original->refresh();
        // Filled up, but never the old number with the new expiry date.
        $this->assertEquals($birth + ['document_type' => 'paspoort', 'document_number' => 'OUD1', 'nationality' => 'Nederlandse'], $original->block(PersonBlock::Identity));
        $this->assertSame(['particulars' => 'Ernstige notenallergie'], $original->block(PersonBlock::Health));
    }

    public function test_a_document_of_the_duplicate_fills_an_empty_one_as_a_whole(): void
    {
        [$original, $duplicate] = $this->pairWith(
            ['identity_data' => ['document_valid_until' => '2035-01-01']],
            ['identity_data' => ['document_type' => 'paspoort', 'document_number' => 'NX1', 'document_valid_until' => '2035-01-01']],
        );
        $this->merge(User::factory()->role(Role::Office)->create(), $original, $duplicate)->assertOk();
        $this->assertEquals(['document_type' => 'paspoort', 'document_number' => 'NX1', 'document_valid_until' => '2035-01-01'], $original->refresh()->block(PersonBlock::Identity));
    }

    public function test_the_same_document_is_completed_with_the_expiry_date_of_the_duplicate(): void
    {
        $document = ['document_type' => 'paspoort', 'document_number' => 'NX1'];
        [$original, $duplicate] = $this->pairWith(
            ['identity_data' => $document],
            ['identity_data' => ['document_number' => 'nx1', 'document_valid_until' => '2035-01-01']],
        );
        $this->merge(User::factory()->role(Role::Office)->create(), $original, $duplicate)->assertOk();
        $this->assertEquals($document + ['document_valid_until' => '2035-01-01'], $original->refresh()->block(PersonBlock::Identity));
    }

    public function test_a_differing_block_without_its_right_blocks_the_merge(): void
    {
        [$original, $duplicate] = $this->pairWith(['special_data' => ['church' => 'PKN']], ['special_data' => ['church' => 'CGK']]);

        $this->merge(User::factory()->role(Role::Office)->create(), $original, $duplicate, ['religie' => 'remove'])
            ->assertUnprocessable()->assertJsonValidationErrors('blocks');
        $this->assertSame(['church' => 'PKN'], $original->refresh()->block(PersonBlock::Religion));

        $this->merge(User::factory()->role(Role::Administrator)->create(), $original, $duplicate, ['religie' => 'remove'])->assertOk();
        $this->assertSame(['church' => 'CGK'], $original->refresh()->block(PersonBlock::Religion));
    }

    public function test_a_withdrawn_consent_never_comes_back_with_a_merge(): void
    {
        // Both directions: the withdrawal is on the person that stays, or on the duplicate.
        foreach ([true, false] as $onOriginal) {
            $data = ['health_data' => ['particulars' => 'Epilepsie']];
            [$original, $duplicate] = $onOriginal ? $this->pairWith([], $data) : $this->pairWith($data, []);
            [$withdrawn, $open] = $onOriginal ? [$original, $duplicate] : [$duplicate, $original];
            $withdrawn->consents()->create(['kind' => ConsentKind::Health->value, 'given_by' => 'deelnemer', 'text_version' => 'x', 'given_at' => now()->subYear()])
                ->forceFill(['withdrawn_at' => now()->subDay()])->save();
            $open->consents()->create(['kind' => ConsentKind::Health->value, 'given_by' => 'deelnemer', 'text_version' => 'x', 'given_at' => now()->subYears(2)]);
            $office = User::factory()->role(Role::Office)->create();

            $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson('/api/deelnemers/'.$duplicate->id.'/samenvoegen')
                ->assertOk()->assertJsonPath('data.blocks.2.consent_ended', true);
            $this->merge($office, $original, $duplicate, ['gezondheid' => 'remove'])->assertOk();

            $original->refresh();
            $this->assertFalse($original->hasBlock(PersonBlock::Health));
            $this->assertFalse($original->hasActiveConsent(ConsentKind::Health));
            $this->assertStringContainsString('gezondheid:withdrawn', (string) json_encode(AuditEntry::query()->where('subject_id', $original->id)->sole()->metadata));
        }
    }

    public function test_a_consent_given_after_the_withdrawal_counts(): void
    {
        [$original, $duplicate] = $this->pairWith([], ['health_data' => ['particulars' => 'Epilepsie']]);
        $original->consents()->create(['kind' => ConsentKind::Health->value, 'given_by' => 'deelnemer', 'text_version' => 'x', 'given_at' => now()->subYear()])
            ->forceFill(['withdrawn_at' => now()->subMonth()])->save();
        $duplicate->consents()->create(['kind' => ConsentKind::Health->value, 'given_by' => 'deelnemer', 'text_version' => 'x', 'given_at' => now()->subDay()]);

        $this->merge(User::factory()->role(Role::Office)->create(), $original, $duplicate)->assertOk();
        $this->assertSame(['particulars' => 'Epilepsie'], $original->refresh()->block(PersonBlock::Health));
        $this->assertTrue($original->hasActiveConsent(ConsentKind::Health));
    }

    public function test_an_unreadable_block_gives_a_clear_answer(): void
    {
        [$original, $duplicate] = $this->pairWith([], ['health_data' => ['particulars' => 'Epilepsie']]);
        Person::query()->whereKey($original->id)->toBase()->update(['health_data' => $duplicate->getRawOriginal('health_data')]);
        $office = User::factory()->role(Role::Office)->create();

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson('/api/deelnemers/'.$duplicate->id.'/samenvoegen')
            ->assertOk()->assertJsonPath('data.unreadable', true)->assertJsonPath('data.blocks.0.differs', false);
        $this->merge($office, $original, $duplicate)->assertStatus(409);
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$original->id.'/blokken/gezondheid/inzien')
            ->assertStatus(409)->assertJsonPath('message', UnreadableBlock::MESSAGE);
        $this->assertNotNull(Person::query()->find($duplicate->id));
        $this->assertSame(0, AuditEntry::query()->count());
        // It may well be somebody else: that answer stays possible.
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/deelnemers/'.$duplicate->id.'/niet-dubbel')->assertOk();
        $this->assertNull($duplicate->refresh()->duplicate_of);
    }
}
