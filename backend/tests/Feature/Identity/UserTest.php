<?php

namespace Tests\Feature\Identity;

use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_get_a_uuid_and_the_password_is_hashed_and_hidden(): void
    {
        $user = User::factory()->create();

        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $user->id);
        $this->assertStringStartsWith('$2y$', $user->password);
        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('remember_token', $user->toArray());
    }

    public function test_the_database_refuses_an_address_with_capitals(): void
    {
        $this->expectException(QueryException::class);

        DB::table('users')->insert([
            'id' => '0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11',
            'name' => 'X',
            'email' => 'Hoofdletter@example.com',
            'password' => 'x',
        ]);
    }

    public function test_only_users_without_rights_on_special_data_may_stay_logged_in(): void
    {
        $this->assertTrue((new User)->mayStayLoggedIn());
        $this->assertTrue((new User)->forceFill(['role' => Role::Editor])->mayStayLoggedIn());
        $this->assertTrue((new User)->forceFill(['role' => Role::Accounting])->mayStayLoggedIn());
        $this->assertFalse((new User)->forceFill(['role' => Role::Office])->mayStayLoggedIn());
        $this->assertFalse((new User)->forceFill(['role' => Role::TripLeader])->mayStayLoggedIn());
        $this->assertFalse((new User)->forceFill(['role' => Role::Administrator])->mayStayLoggedIn());
    }
}
