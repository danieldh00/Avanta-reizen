<?php

namespace Tests\Feature\Persons;

use App\Domains\Persons\ConsentKind;
use App\Domains\Persons\Person;
use App\Domains\Persons\PersonBlock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Shared setup for the participant tests: a test vault key and a helper to create a person.
 */
abstract class PersonsTestCase extends TestCase
{
    use RefreshDatabase;

    /** Test key (never a real key). */
    protected const KEY = '000102030405060708090a0b0c0d0e0f101112131415161718191a1b1c1d1e1f';

    protected const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['vault.key' => self::KEY, 'vault.key_file' => null, 'vault.previous_keys' => '', 'vault.previous_keys_file' => null]);
    }

    /**
     * @param  array<string, string>  $plain
     * @param  array<string, array<string, string>>  $blocks  block column => fields
     * @param  list<ConsentKind>  $consents
     */
    protected function person(array $plain = [], array $blocks = [], array $consents = []): Person
    {
        $person = new Person(array_merge([
            'first_names' => 'Johanna Maria',
            'call_name' => 'Anne',
            'last_name' => 'de Vries',
            'email' => 'anne@example.com',
            'mobile' => '0612345678',
            'city' => 'Zwolle',
        ], $plain));
        foreach ($blocks as $column => $fields) {
            $person->setBlock(PersonBlock::from($column), $fields);
        }
        $person->save();
        foreach ($consents as $kind) {
            $person->consents()->create(['kind' => $kind->value, 'given_by' => 'deelnemer', 'text_version' => '2026-12']);
        }

        return $person;
    }
}
