<?php

namespace Tests\Feature\Persons;

use App\Domains\Persons\Person;
use App\Domains\Persons\PersonBlock;
use App\Domains\Persons\PersonMatchKey;
use App\Domains\Persons\PersonRegistry;
use App\Support\Vault\Vault;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;

/**
 * Deduplication for public forms: never overwrite a known person, fill empty fields, mark possible duplicates; and
 * the match key with key rotation (`vault:rotate`).
 */
class PersonRegistryTest extends PersonsTestCase
{
    private const NEW_KEY = '1f1e1d1c1b1a191817161514131211100f0e0d0c0b0a09080706050403020100';

    /**
     * @param  array<string, string>  $plain
     * @param  array<string, array<string, string>>  $blocks
     */
    private function register(array $plain = [], array $blocks = []): Person
    {
        return app(PersonRegistry::class)->register(array_merge([
            'first_names' => 'Johanna Maria', 'last_name' => 'de Vries', 'email' => 'Anne@Example.com', 'city' => 'Zwolle',
        ], $plain), array_merge(['identity_data' => ['birth_date' => '2001-02-03']], $blocks));
    }

    public function test_the_same_person_is_found_and_only_empty_fields_are_filled(): void
    {
        $first = $this->register();
        $again = $this->register(['mobile' => '0612345678', 'city' => ' zwolle '], ['health_data' => ['particulars' => 'Astma']]);

        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, Person::query()->count());
        $fresh = Person::query()->findOrFail($first->id);
        $this->assertSame('0612345678', $fresh->mobile);
        $this->assertSame('Zwolle', $fresh->city);
        $this->assertSame(['particulars' => 'Astma'], $fresh->block(PersonBlock::Health));
        $this->assertSame('anne@example.com', $fresh->email);
        $this->assertNull($fresh->duplicate_of);
    }

    public function test_a_differing_field_creates_a_possible_duplicate(): void
    {
        $first = $this->register();
        $other = $this->register(['city' => 'Ede']);

        $this->assertNotSame($first->id, $other->id);
        $this->assertSame($first->id, $other->duplicate_of);
        $this->assertSame('Zwolle', Person::query()->findOrFail($first->id)->city);
    }

    public function test_the_same_address_with_another_birth_date_is_a_possible_duplicate(): void
    {
        $first = $this->register();
        $sibling = $this->register(['first_names' => 'Piet'], ['identity_data' => ['birth_date' => '2004-05-06']]);

        $this->assertSame($first->id, $sibling->duplicate_of);
        $this->assertNull($this->register(['email' => 'nieuw@example.com'])->duplicate_of);
    }

    public function test_the_birth_date_is_not_stored_readable(): void
    {
        $person = $this->register();
        $row = (array) DB::table('persons')->where('id', $person->id)->first();

        $this->assertStringNotContainsString('2001-02-03', (string) json_encode($row));
        $this->assertSame(app(PersonMatchKey::class)->for('anne@example.com', '2001-02-03'), $row['match_key']);
    }

    public function test_rotation_reseals_blocks_and_recomputes_match_keys(): void
    {
        $person = $this->register(blocks: ['emergency_data' => ['emergency_phone' => '0201234567']]);
        $oldKey = $person->match_key;

        config(['vault.key' => self::NEW_KEY, 'vault.previous_keys' => self::KEY]);
        $this->app->forgetInstance(Vault::class);
        // Before the rotation the old match key still finds the person.
        $this->assertSame($person->id, $this->register()->id);

        $this->rotate(['--dry-run' => true])->expectsOutput('persons: 1 te doen')->assertSuccessful();
        $this->rotate([])->expectsOutput('persons: 1 bijgewerkt')->expectsOutput('persons.match_key: 1 bijgewerkt')->assertSuccessful();

        config(['vault.previous_keys' => '']);
        $this->app->forgetInstance(Vault::class);
        $fresh = Person::query()->findOrFail($person->id);
        $this->assertNotSame($oldKey, $fresh->match_key);
        $this->assertSame(['emergency_phone' => '0201234567'], $fresh->block(PersonBlock::Emergency));
        $this->assertSame($person->id, $this->register()->id);
    }

    public function test_recomputing_the_match_keys_skips_an_erased_person(): void
    {
        $person = $this->register();
        Person::query()->whereKey($person->id)->update(['anonymized_at' => now(), 'match_key' => '']);

        $this->assertSame(0, app(PersonMatchKey::class)->recomputeAll());
        $this->assertSame('', Person::query()->findOrFail($person->id)->match_key);
    }

    /**
     * @param  array<string, bool>  $options
     */
    private function rotate(array $options): PendingCommand
    {
        $command = $this->artisan('vault:rotate', $options);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }

    public function test_a_known_person_with_an_unreadable_block_never_refuses_a_booking(): void
    {
        $known = $this->register();
        $other = $this->person(['email' => 'ander@example.com'], ['emergency_data' => ['emergency_phone' => '0611111111']]);
        Person::query()->whereKey($known->id)->toBase()->update(['emergency_data' => $other->getRawOriginal('emergency_data')]);

        $again = $this->register();

        $this->assertNotSame($known->id, $again->id);
        $this->assertSame($known->id, $again->duplicate_of);
        $this->assertSame($other->getRawOriginal('emergency_data'), $known->refresh()->getRawOriginal('emergency_data'));
    }

    public function test_the_key_rotation_skips_and_names_a_damaged_block_and_finishes_the_rest(): void
    {
        $broken = $this->person(['email' => 'stuk@example.com'], ['identity_data' => ['birth_date' => '2001-02-03']]);
        $fine = $this->person(['email' => 'heel@example.com'], ['identity_data' => ['birth_date' => '2001-02-03']]);
        Person::query()->whereKey($broken->id)->toBase()->update(['identity_data' => $fine->getRawOriginal('identity_data')]);
        $oldKey = $fine->match_key;
        config(['vault.key' => str_repeat('ab', 32), 'vault.previous_keys' => self::KEY]);
        $this->app->forgetInstance(Vault::class);

        $command = $this->artisan('vault:rotate');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->expectsOutputToContain('Niet te openen: persons.identity_data '.$broken->id)->assertFailed()->run();

        config(['vault.previous_keys' => '']);
        $this->app->forgetInstance(Vault::class);
        $fine->refresh();
        $this->assertSame('2001-02-03', $fine->birthDate());
        $this->assertNotSame($oldKey, $fine->match_key);
    }
}
