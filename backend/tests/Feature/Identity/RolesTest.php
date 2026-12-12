<?php

namespace Tests\Feature\Identity;

use App\Domains\Identity\Permission;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\Support\ApiContract;
use Tests\TestCase;

/**
 * Roles, rights and Gates: the same bundles as the current app, enforced on the server.
 */
class RolesTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    public function test_roles_carry_the_same_rights_as_the_current_app(): void
    {
        $this->assertCount(18, Permission::cases());
        $this->assertSame(Permission::cases(), Role::Administrator->permissions());
        $this->assertSame(
            ['aanmeldingen', 'deelnemers', 'gegevens.identiteit', 'gegevens.gezondheid', 'export.deelnemers'],
            array_map(fn (Permission $permission): string => $permission->value, Role::TripLeader->permissions()),
        );
        $this->assertSame(['media', 'content'], array_map(fn (Permission $permission): string => $permission->value, Role::Editor->permissions()));
        $this->assertNotContains(Permission::Users, Role::Office->permissions());
        $this->assertNotContains(Permission::DataReligion, Role::Office->permissions());
        foreach (Permission::cases() as $permission) {
            $this->assertNotSame('', $permission->description());
        }
        foreach (Role::cases() as $role) {
            $this->assertNotSame('', $role->label());
        }
    }

    public function test_a_user_without_a_role_has_no_rights(): void
    {
        $user = User::factory()->create();

        $this->assertSame([], $user->permissions());
        foreach (Permission::cases() as $permission) {
            $this->assertFalse(Gate::forUser($user)->allows($permission->value));
        }
    }

    public function test_every_right_is_a_gate_with_its_own_name(): void
    {
        $office = User::factory()->role(Role::Office)->create();

        $this->assertTrue(Gate::forUser($office)->allows('reizen'));
        $this->assertTrue(Gate::forUser($office)->allows('gegevens.gezondheid'));
        $this->assertFalse(Gate::forUser($office)->allows('gebruikers'));
        $this->assertFalse(Gate::forUser($office)->allows('gegevens.religie'));
    }

    public function test_trip_leaders_only_have_rights_for_their_own_departures(): void
    {
        $leader = User::factory()->role(Role::TripLeader)->create();
        $office = User::factory()->role(Role::Office)->create();

        $this->assertTrue($leader->hasPermission(Permission::Participants));
        $this->assertFalse($leader->hasGlobalPermission(Permission::Participants));
        $this->assertTrue($office->hasGlobalPermission(Permission::Participants));
        $this->assertFalse($office->hasGlobalPermission(Permission::Users));
    }

    public function test_a_route_with_can_answers_401_without_session_and_403_without_the_right(): void
    {
        Route::middleware(['api', 'auth:sanctum', 'can:reizen'])->get('/api/test-trips', fn () => ['ok' => true]);

        $this->withHeaders(self::SPA_ORIGIN)->getJson('/api/test-trips')->assertUnauthorized();

        $this->actingAs(User::factory()->role(Role::Editor)->create())
            ->withHeaders(self::SPA_ORIGIN)->getJson('/api/test-trips')->assertForbidden();

        $this->actingAs(User::factory()->role(Role::Office)->create())
            ->withHeaders(self::SPA_ORIGIN)->getJson('/api/test-trips')->assertOk()->assertExactJson(['ok' => true]);
    }

    public function test_the_current_user_lists_role_and_rights(): void
    {
        $response = $this->actingAs(User::factory()->role(Role::Accounting)->create())
            ->withHeaders(self::SPA_ORIGIN)->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('role', 'boekhouding')
            ->assertJsonPath('role_label', 'Boekhouding')
            ->assertJsonPath('permissions', ['deelnemers', 'betalingen', 'facturen', 'kpis'])
            ->assertJsonPath('trip_scoped', false)
            ->assertJsonPath('may_stay_logged_in', true);
        ApiContract::assertMatches($response, 'identity.user');
    }

    public function test_the_database_accepts_every_role(): void
    {
        // Fails when a role is added to the enum without a migration that widens the CHECK constraint.
        foreach (Role::cases() as $role) {
            $this->assertSame($role, User::factory()->role($role)->create()->refresh()->role);
        }
    }

    public function test_the_database_refuses_an_unknown_role(): void
    {
        $user = User::factory()->create();

        $this->expectException(QueryException::class);
        DB::table('users')->where('id', $user->id)->update(['role' => 'superuser']);
    }

    public function test_a_role_cannot_be_mass_assigned_from_input(): void
    {
        // Request input passed to create() or fill() must never grant a role (privilege escalation).
        $this->expectException(MassAssignmentException::class);

        new User(['name' => 'X', 'email' => 'x@example.com', 'password' => 'secret-password', 'role' => 'beheerder']);
    }
}
