<?php

namespace Tests\Feature\Users;

use App\Domains\Audit\AuditEntry;
use App\Domains\Guides\Guide;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Users\InviteNotification;
use App\Domains\Users\UserManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Support\ApiContract;
use Tests\TestCase;

/**
 * /api/gebruikers: only with the right `gebruikers`, every change audited, and no way to lock the organisation out.
 */
class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private const SPA = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private function admin(): User
    {
        return User::factory()->role(Role::Administrator)->create(['name' => 'Anna Beheer']);
    }

    public function test_the_list_needs_a_session_and_the_right(): void
    {
        $this->withHeaders(self::SPA)->getJson('/api/gebruikers')->assertUnauthorized();
        $this->actingAs(User::factory()->role(Role::Office)->create())
            ->withHeaders(self::SPA)->getJson('/api/gebruikers')->assertForbidden();
        $this->actingAs(User::factory()->role(Role::Office)->create())
            ->withHeaders(self::SPA)->postJson('/api/gebruikers', ['name' => 'X', 'email' => 'x@example.com'])
            ->assertForbidden();
    }

    public function test_the_list_shows_users_without_secrets(): void
    {
        $admin = $this->admin();
        User::factory()->role(Role::Editor)->create(['name' => 'Bert Redactie', 'email' => 'bert@example.com']);

        $response = $this->actingAs($admin)->withHeaders(self::SPA)->getJson('/api/gebruikers')->assertOk();

        $response->assertJsonPath('data.1.name', 'Bert Redactie')
            ->assertJsonPath('data.1.role', 'redacteur')
            ->assertJsonPath('data.1.role_label', 'Redacteur')
            ->assertJsonPath('data.1.blocked', false)
            ->assertJsonPath('data.1.invite_pending', false);
        $this->assertStringNotContainsString('password', $response->getContent() ?: '');
        $this->assertStringNotContainsString('remember_token', $response->getContent() ?: '');
        ApiContract::assertMatches($response, 'users.index');
    }

    public function test_inviting_creates_the_user_and_sends_a_link(): void
    {
        Notification::fake();
        $admin = $this->admin();

        $this->actingAs($admin)->withHeaders(self::SPA)
            ->postJson('/api/gebruikers', ['name' => 'Kim Kantoor', 'email' => 'Kim@Example.com', 'role' => 'kantoor'])
            ->assertCreated()
            ->assertJsonPath('data.email', 'kim@example.com')
            ->assertJsonPath('data.role', 'kantoor')
            // Without a mail server the screen says that no mail goes out.
            ->assertJsonPath('data.mail_sent', false);

        $kim = User::query()->where('email', 'kim@example.com')->firstOrFail();
        $this->assertSame(Role::Office, $kim->role);
        Notification::assertSentTo($kim, InviteNotification::class, function (InviteNotification $notification) use ($kim): bool {
            $url = $notification->url($kim);
            $expected = rtrim(config()->string('app.url'), '/').'/wachtwoord-instellen#token='.$notification->token;

            return str_starts_with($url, $expected) && str_ends_with($url, '&email=kim%40example.com');
        });
        $this->assertTrue(AuditEntry::query()->where('action', 'user.invited')->where('subject_id', $kim->id)->where('actor_id', $admin->id)->exists());
    }

    public function test_inviting_refuses_a_known_address_and_an_unknown_role(): void
    {
        Notification::fake();
        $admin = $this->admin();
        User::factory()->create(['email' => 'kim@example.com']);

        $this->actingAs($admin)->withHeaders(self::SPA)
            ->postJson('/api/gebruikers', ['name' => 'Kim', 'email' => 'KIM@example.com'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->actingAs($admin)->withHeaders(self::SPA)
            ->postJson('/api/gebruikers', ['name' => 'Ed', 'email' => 'ed@example.com', 'role' => 'superuser'])
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        Notification::assertNothingSent();
    }

    public function test_changing_name_and_role_is_audited(): void
    {
        $admin = $this->admin();
        $user = User::factory()->role(Role::Editor)->create();

        $this->actingAs($admin)->withHeaders(self::SPA)
            ->patchJson("/api/gebruikers/{$user->id}", ['name' => 'Nieuwe naam', 'role' => 'boekhouding'])
            ->assertOk()->assertJsonPath('data.role', 'boekhouding');

        $this->assertSame(Role::Accounting, $user->refresh()->role);
        $entry = AuditEntry::query()->where('action', 'user.updated')->firstOrFail();
        $this->assertEquals(['role_before' => 'redacteur', 'role' => 'boekhouding'], $entry->metadata);
    }

    public function test_nobody_changes_their_own_role_or_removes_the_last_administrator(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->withHeaders(self::SPA)
            ->patchJson("/api/gebruikers/{$admin->id}", ['name' => 'Anna', 'role' => 'kantoor'])
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->actingAs($admin)->withHeaders(self::SPA)
            ->patchJson("/api/gebruikers/{$admin->id}", ['name' => 'Anna B.', 'role' => 'beheerder'])
            ->assertOk();

        $other = User::factory()->role(Role::Administrator)->create();
        $other->forceFill(['blocked_at' => now()])->save();
        $second = $this->admin();
        // $admin is the only active administrator besides $second; demoting $second is allowed, then $admin is last.
        $this->actingAs($admin)->withHeaders(self::SPA)
            ->patchJson("/api/gebruikers/{$second->id}", ['name' => 'X', 'role' => null])->assertOk();
        $this->actingAs($second->refresh())->withHeaders(self::SPA)
            ->patchJson("/api/gebruikers/{$admin->id}", ['name' => 'Anna', 'role' => 'kantoor'])->assertForbidden();
    }

    public function test_the_last_active_administrator_cannot_be_demoted_by_another_user_manager(): void
    {
        $admin = $this->admin();
        $manager = User::factory()->role(Role::Administrator)->create();
        $manager->forceFill(['blocked_at' => now()])->save();
        $active = $this->admin();

        $this->actingAs($active)->withHeaders(self::SPA)
            ->postJson("/api/gebruikers/{$admin->id}/blokkeren")->assertOk();
        $this->actingAs($active)->withHeaders(self::SPA)
            ->postJson("/api/gebruikers/{$manager->id}/deblokkeren")->assertOk();
        $this->actingAs($manager->refresh())->withHeaders(self::SPA)
            ->postJson("/api/gebruikers/{$active->id}/blokkeren")->assertOk();
        $this->actingAs($manager)->withHeaders(self::SPA)
            ->patchJson("/api/gebruikers/{$manager->id}", ['name' => 'M', 'role' => null])
            ->assertUnprocessable();
    }

    public function test_blocking_ends_the_sessions_and_unblocking_lifts_it(): void
    {
        $admin = $this->admin();
        $user = User::factory()->role(Role::Office)->create();
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $rememberToken = $user->getRememberToken();

        $this->actingAs($admin)->withHeaders(self::SPA)
            ->postJson("/api/gebruikers/{$user->id}/blokkeren")->assertOk()->assertJsonPath('data.blocked', true);

        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertNotSame($rememberToken, $user->refresh()->getRememberToken());
        $this->assertTrue(AuditEntry::query()->where('action', 'user.blocked')->exists());

        $this->actingAs($admin)->withHeaders(self::SPA)
            ->postJson("/api/gebruikers/{$user->id}/deblokkeren")->assertOk()->assertJsonPath('data.blocked', false);
        $this->assertFalse($user->refresh()->isBlocked());
    }

    public function test_a_blocked_user_cannot_log_in_and_a_login_is_remembered(): void
    {
        $user = User::factory()->create(['email' => 'kim@example.com', 'password' => 'een-lang-wachtwoord']);
        $user->forceFill(['blocked_at' => now()])->save();

        $this->withHeaders(self::SPA)
            ->postJson('/api/auth/login', ['email' => 'kim@example.com', 'password' => 'een-lang-wachtwoord'])
            ->assertUnprocessable();

        $user->forceFill(['blocked_at' => null])->save();
        $this->withHeaders(self::SPA)
            ->postJson('/api/auth/login', ['email' => 'kim@example.com', 'password' => 'een-lang-wachtwoord'])
            ->assertOk();
        $this->assertNotNull($user->refresh()->last_login_at);
    }

    public function test_nobody_blocks_themselves_and_unknown_users_give_404(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->withHeaders(self::SPA)
            ->postJson("/api/gebruikers/{$admin->id}/blokkeren")->assertUnprocessable()->assertJsonValidationErrors('user');
        $this->actingAs($admin)->withHeaders(self::SPA)
            ->postJson('/api/gebruikers/0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11/blokkeren')->assertNotFound();
    }

    public function test_two_administrators_cannot_demote_each_other_in_turn(): void
    {
        $anna = $this->admin();
        $bert = $this->admin();
        $manager = app(UserManager::class);

        $manager->update($anna, $bert, 'Bert', Role::Office);

        $this->expectException(ValidationException::class);
        $manager->update($bert, $anna, 'Anna', Role::Office);
    }

    public function test_a_new_invitation_only_for_an_account_that_is_not_in_use(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $active = User::factory()->create(['email_verified_at' => null, 'last_login_at' => now()]);
        $accepted = User::factory()->create();
        $blocked = User::factory()->create(['email_verified_at' => null, 'blocked_at' => now()]);

        foreach ([$active, $accepted, $blocked] as $user) {
            $this->actingAs($admin)->withHeaders(self::SPA)
                ->postJson("/api/gebruikers/{$user->id}/uitnodiging")
                ->assertUnprocessable()->assertJsonValidationErrors('user');
        }
        Notification::assertNothingSent();
        $this->assertFalse(AuditEntry::query()->where('action', 'user.invite_resent')->exists());
    }

    public function test_a_new_invitation_can_be_sent(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $user = User::factory()->create(['email_verified_at' => null]);

        $this->actingAs($admin)->withHeaders(self::SPA)
            ->postJson("/api/gebruikers/{$user->id}/uitnodiging")->assertOk();

        Notification::assertSentTo($user, InviteNotification::class);
        $this->assertTrue(AuditEntry::query()->where('action', 'user.invite_resent')->exists());
    }

    public function test_a_trip_leader_is_linked_to_a_guide_profile(): void
    {
        $admin = $this->admin();
        $leader = User::factory()->role(Role::TripLeader)->create();
        $guide = Guide::query()->create(['name' => 'Jan', 'slug' => 'jan-koppeling']);
        $as = $this->actingAs($admin)->withHeaders(self::SPA);
        $url = "/api/gebruikers/{$leader->id}";

        $as->patchJson($url, ['name' => 'Leider', 'role' => 'reisleider', 'guide_id' => '01a26938-0000-7000-8000-000000000009'])
            ->assertUnprocessable()->assertJsonValidationErrors('guide_id');
        $as->patchJson($url, ['name' => 'Leider', 'role' => 'reisleider', 'guide_id' => 'geen-uuid'])
            ->assertUnprocessable()->assertJsonValidationErrors('guide_id');
        $as->patchJson($url, ['name' => 'Leider', 'role' => 'reisleider', 'guide_id' => $guide->id])
            ->assertOk()->assertJsonPath('data.guide_id', $guide->id);
        $entry = AuditEntry::query()->where('action', 'user.updated')->latest('id')->firstOrFail();
        $this->assertEquals(['role_before' => 'reisleider', 'role' => 'reisleider', 'guide_id_before' => null, 'guide_id' => $guide->id], $entry->metadata);

        // Without guide_id the link stays; another role drops it.
        $as->patchJson($url, ['name' => 'Leider 2', 'role' => 'reisleider'])->assertOk()->assertJsonPath('data.guide_id', $guide->id);
        $as->patchJson($url, ['name' => 'Leider 2', 'role' => 'kantoor', 'guide_id' => $guide->id])->assertOk()->assertJsonPath('data.guide_id', null);
        $this->assertNull($leader->refresh()->guide_id);

        // Only with the right gebruikers.
        $this->actingAs($leader)->withHeaders(self::SPA)->patchJson($url, ['name' => 'X', 'role' => 'reisleider', 'guide_id' => $guide->id])
            ->assertForbidden();
    }

    public function test_a_role_that_may_not_stay_logged_in_ends_the_remembered_login(): void
    {
        $admin = $this->admin();
        $user = User::factory()->role(Role::Editor)->create();
        $user->setRememberToken('oud');
        $user->save();
        $change = fn (string $role) => $this->actingAs($admin)->withHeaders(self::SPA)
            ->patchJson("/api/gebruikers/{$user->id}", ['name' => 'Kim', 'role' => $role])->assertOk();

        $change('redacteur');
        $this->assertSame('oud', $user->refresh()->getRememberToken());
        $change('kantoor');
        $this->assertNotSame('oud', $user->refresh()->getRememberToken());
    }
}
