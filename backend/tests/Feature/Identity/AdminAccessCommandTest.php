<?php

namespace Tests\Feature\Identity;

use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * user:admin-access: the first administrator of the new CRM, or access back for one who is locked out.
 */
class AdminAccessCommandTest extends TestCase
{
    use RefreshDatabase;

    private function temporaryPassword(): string
    {
        $lines = array_values(array_filter(array_map(trim(...), explode("\n", Artisan::output()))));

        return $lines[1] ?? '';
    }

    public function test_a_new_address_becomes_an_administrator_with_a_temporary_password(): void
    {
        $this->assertSame(0, Artisan::call('user:admin-access', ['email' => ' Daniel@Example.com ']));
        $password = $this->temporaryPassword();
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{20}$/', $password);

        $user = User::query()->where('email', 'daniel@example.com')->sole();
        $this->assertSame(Role::Administrator, $user->role);
        $this->assertSame('daniel', $user->name);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check($password, $user->password));
        $entry = AuditEntry::query()->where('action', 'user.admin_access')->sole();
        $this->assertSame($user->id, $entry->subject_id);
        $this->assertSame(['created' => true], $entry->metadata);
    }

    public function test_an_existing_user_gets_the_role_back_is_unblocked_and_loses_two_factor_and_sessions(): void
    {
        $user = User::factory()->role(Role::Editor)->create([
            'email' => 'kantoor@example.com',
            'name' => 'Kantoor',
            'blocked_at' => now(),
            'two_factor_secret' => 'versleuteld',
            'two_factor_confirmed_at' => now(),
            'remember_token' => 'oud-token',
        ]);

        $this->assertSame(0, Artisan::call('user:admin-access', ['email' => 'kantoor@example.com']));
        $password = $this->temporaryPassword();

        $user->refresh();
        $this->assertSame(Role::Administrator, $user->role);
        $this->assertSame('Kantoor', $user->name);
        $this->assertNull($user->blocked_at);
        $this->assertFalse($user->hasTwoFactor());
        $this->assertNotSame('oud-token', $user->getRememberToken());
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertSame(['created' => false], AuditEntry::query()->where('action', 'user.admin_access')->sole()->metadata);
    }

    public function test_an_invalid_address_changes_nothing(): void
    {
        $this->assertSame(1, Artisan::call('user:admin-access', ['email' => 'geen-adres']));
        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, AuditEntry::query()->count());
    }
}
