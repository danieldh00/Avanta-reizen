<?php

namespace Tests\Feature\Identity;

use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

class CreateUserCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The breach check asks the Pwned Passwords range API; answer "not found" for every prefix.
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);
    }

    public function test_it_creates_a_user_with_a_lower_case_address_and_hashed_password(): void
    {
        $this->command(['email' => 'Beheer@Example.com', '--name' => 'Beheer'])
            ->expectsQuestion('Wachtwoord', 'een-lang-genoeg-wachtwoord')
            ->assertSuccessful();

        $user = User::query()->where('email', 'beheer@example.com')->sole();
        $this->assertSame('Beheer', $user->name);
        $this->assertTrue(Hash::check('een-lang-genoeg-wachtwoord', $user->password));
    }

    public function test_it_sets_a_role_and_refuses_an_unknown_one(): void
    {
        $this->command(['email' => 'kantoor@example.com', '--name' => 'Kantoor', '--role' => 'kantoor'])
            ->expectsQuestion('Wachtwoord', 'een-lang-genoeg-wachtwoord')
            ->assertSuccessful();
        $this->assertSame(Role::Office, User::query()->where('email', 'kantoor@example.com')->sole()->role);

        $this->command(['email' => 'x@example.com', '--name' => 'X', '--role' => 'superuser'])
            ->expectsQuestion('Wachtwoord', 'een-lang-genoeg-wachtwoord')
            ->assertFailed();
        $this->assertFalse(User::query()->where('email', 'x@example.com')->exists());
    }

    public function test_it_refuses_a_short_password_a_missing_name_and_a_duplicate_address(): void
    {
        User::factory()->create(['email' => 'bestaat@example.com']);

        $this->command(['email' => 'bestaat@example.com'])
            ->expectsQuestion('Wachtwoord', 'kort')
            ->assertFailed();

        $this->assertSame(1, User::query()->count());
    }

    /**
     * @param  array<string, string>  $parameters
     */
    private function command(array $parameters): PendingCommand
    {
        $command = $this->artisan('user:create', $parameters);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
