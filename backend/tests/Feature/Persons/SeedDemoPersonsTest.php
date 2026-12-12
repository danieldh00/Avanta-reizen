<?php

namespace Tests\Feature\Persons;

use App\Domains\Persons\Person;
use App\Domains\Persons\PersonBlock;
use Illuminate\Testing\PendingCommand;

/**
 * `persons:demo`: made-up participants for e2e and test environments, never in production.
 */
class SeedDemoPersonsTest extends PersonsTestCase
{
    private function demo(): PendingCommand
    {
        $command = $this->artisan('persons:demo');
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }

    public function test_it_creates_the_demo_persons_once(): void
    {
        $this->demo()->expectsOutput('Deelnemers aangemaakt: 3')->assertSuccessful();
        $this->demo()->expectsOutput('Deelnemers aangemaakt: 0')->assertSuccessful();

        $anne = Person::query()->where('email', 'test-anne@example.com')->firstOrFail();
        $this->assertSame(['particulars' => 'Notenallergie'], $anne->block(PersonBlock::Health));
        $this->assertSame(2, $anne->consents()->count());
        $this->assertSame(0, Person::query()->where('email', 'not like', '%@example.com')->count());
    }

    public function test_it_refuses_in_production(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->demo()->expectsOutput('Niet in productie.')->assertFailed();
        $this->assertSame(0, Person::query()->count());
    }
}
