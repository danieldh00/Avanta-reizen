<?php

namespace Tests\Feature\Users;

use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The question of the existing app whether someone still is an active administrator. */
class ActiveAdminTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/public/beheerder-actief';

    private const SITE = ['X-Avanta-Site-Token' => 'site-token-voor-test'];

    public function test_only_an_administrator_who_is_not_blocked_is_active(): void
    {
        config(['services.public_site.token' => 'site-token-voor-test']);
        User::factory()->create(['email' => 'beheer@example.org', 'role' => Role::Administrator]);
        User::factory()->create(['email' => 'weg@example.org', 'role' => Role::Administrator, 'blocked_at' => now()]);
        User::factory()->create(['email' => 'kantoor@example.org', 'role' => Role::Office]);

        $answers = [' Beheer@Example.org ' => true, 'weg@example.org' => false, 'kantoor@example.org' => false, 'onbekend@example.org' => false];
        foreach ($answers as $email => $active) {
            $this->postJson(self::URL, ['email' => $email], self::SITE)->assertOk()->assertExactJson(['active' => $active]);
        }
        $this->postJson(self::URL, [], self::SITE)->assertUnprocessable();
        $this->postJson(self::URL, ['email' => ['a']], self::SITE)->assertUnprocessable();
    }

    public function test_without_the_site_token_it_tells_nothing(): void
    {
        $this->postJson(self::URL, ['email' => 'beheer@example.org'], self::SITE)->assertForbidden();
        config(['services.public_site.token' => 'site-token-voor-test']);
        $this->postJson(self::URL, ['email' => 'beheer@example.org'])->assertForbidden();
        $this->postJson(self::URL, ['email' => 'beheer@example.org'], ['X-Avanta-Site-Token' => 'verkeerd'])->assertForbidden();
    }
}
