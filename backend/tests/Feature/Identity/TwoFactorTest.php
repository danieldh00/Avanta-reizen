<?php

namespace Tests\Feature\Identity;

use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\Role;
use App\Domains\Identity\TwoFactorChangedNotification;
use App\Domains\Identity\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Two-factor authentication (phase 3.6): setting it up after a password confirmation, confirming with a first code,
 * the challenge after the password, recovery codes, switching off, the mandatory setting and the reset by an
 * administrator. Every change is audited and switching on or off sends a security mail.
 */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const SPA = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    /** A user with 2FA set up and confirmed; returns the plain secret. */
    private function withTwoFactor(User $user): string
    {
        $secret = app(Google2FA::class)->generateSecretKey();
        $user->forceFill([
            'two_factor_secret' => encrypt($secret),
            'two_factor_recovery_codes' => encrypt(json_encode(['herstel-een', 'herstel-twee'], JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $secret;
    }

    private function code(string $secret): string
    {
        return app(Google2FA::class)->getCurrentOtp($secret);
    }

    private function requireFor(string $who): void
    {
        DB::table('settings')->insert(['id' => (string) Str::uuid(), 'key' => 'two_factor_required_for', 'value' => json_encode($who)]);
    }

    public function test_setting_up_needs_a_recent_password_confirmation(): void
    {
        $user = User::factory()->create()->refresh();

        $this->actingAs($user)->withHeaders(self::SPA)->postJson('/api/auth/user/two-factor-authentication')->assertStatus(423);
        $this->withHeaders(self::SPA)->postJson('/api/auth/user/confirm-password', ['password' => 'fout-wachtwoord'])
            ->assertUnprocessable()->assertJsonPath('errors.password.0', 'Het wachtwoord klopt niet.');
        $this->withHeaders(self::SPA)->postJson('/api/auth/user/confirm-password', ['password' => UserFactory::PASSWORD])->assertCreated();
        $this->withHeaders(self::SPA)->postJson('/api/auth/user/two-factor-authentication')->assertOk();

        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->withHeaders(self::SPA)->getJson('/api/user')->assertJsonPath('two_factor_enabled', false);
        $this->withHeaders(self::SPA)->getJson('/api/auth/user/two-factor-qr-code')->assertOk()->assertJsonStructure(['svg', 'url']);
    }

    public function test_a_first_code_confirms_the_setup_with_audit_and_mail(): void
    {
        Notification::fake();
        $user = User::factory()->create()->refresh();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->withHeaders(self::SPA)->postJson('/api/auth/user/two-factor-authentication')->assertOk();
        $secret = $this->decrypted($user->refresh()->two_factor_secret);

        $this->withHeaders(self::SPA)->postJson('/api/auth/user/confirmed-two-factor-authentication', ['code' => '000000'])
            ->assertUnprocessable();
        $this->withHeaders(self::SPA)->postJson('/api/auth/user/confirmed-two-factor-authentication', ['code' => $this->code($secret)])
            ->assertOk();

        $this->assertTrue($user->refresh()->hasTwoFactor());
        $this->withHeaders(self::SPA)->getJson('/api/user')->assertJsonPath('two_factor_enabled', true);
        $this->assertTrue(AuditEntry::query()->where('action', 'user.two_factor_enabled')->where('actor_id', $user->id)->exists());
        Notification::assertSentTo($user, TwoFactorChangedNotification::class, fn (TwoFactorChangedNotification $mail): bool => $mail->enabled);
        $this->withHeaders(self::SPA)->getJson('/api/auth/user/two-factor-recovery-codes')->assertOk()->assertJsonCount(8);
    }

    public function test_login_asks_for_the_code_after_the_password(): void
    {
        $user = User::factory()->create(['email' => 'kim@example.com']);
        $secret = $this->withTwoFactor($user);

        $this->withHeaders(self::SPA)->postJson('/api/auth/login', ['email' => 'kim@example.com', 'password' => UserFactory::PASSWORD])
            ->assertOk()->assertExactJson(['two_factor' => true]);
        $this->assertGuest();

        $this->withHeaders(self::SPA)->postJson('/api/auth/two-factor-challenge', ['code' => '000000'])->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'De code klopt niet. Kijk in je authenticator-app en probeer het opnieuw.');
        $this->assertTrue(AuditEntry::query()->where('action', 'auth.two_factor_failed')->where('subject_id', $user->id)->exists());
        $this->assertGuest();

        $this->withHeaders(self::SPA)->postJson('/api/auth/two-factor-challenge', ['code' => $this->code($secret)])->assertNoContent();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(AuditEntry::query()->where('action', 'auth.login')->where('actor_id', $user->id)->exists());
    }

    public function test_a_recovery_code_works_once(): void
    {
        $user = User::factory()->create(['email' => 'kim@example.com']);
        $this->withTwoFactor($user);
        $login = fn () => $this->withHeaders(self::SPA)->postJson('/api/auth/login', ['email' => 'kim@example.com', 'password' => UserFactory::PASSWORD]);

        $login()->assertOk();
        $this->withHeaders(self::SPA)->postJson('/api/auth/two-factor-challenge', ['recovery_code' => 'herstel-een'])->assertNoContent();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(AuditEntry::query()->where('action', 'auth.recovery_code_used')->exists());
        $codes = json_decode($this->decrypted($user->refresh()->two_factor_recovery_codes), true);
        $this->assertIsArray($codes);
        $this->assertNotContains('herstel-een', $codes);
    }

    public function test_the_challenge_is_throttled(): void
    {
        $user = User::factory()->create(['email' => 'kim@example.com']);
        $this->withTwoFactor($user);
        $this->withHeaders(self::SPA)->postJson('/api/auth/login', ['email' => 'kim@example.com', 'password' => UserFactory::PASSWORD])->assertOk();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withHeaders(self::SPA)->postJson('/api/auth/two-factor-challenge', ['code' => '000000'])->assertUnprocessable();
        }
        $this->withHeaders(self::SPA)->postJson('/api/auth/two-factor-challenge', ['code' => '000000'])->assertTooManyRequests();
    }

    public function test_the_challenge_has_an_hourly_limit_that_a_new_login_does_not_reset(): void
    {
        $user = User::factory()->create(['email' => 'kim@example.com']);
        $secret = $this->withTwoFactor($user);
        $login = fn () => $this->withHeaders(self::SPA)->postJson('/api/auth/login', ['email' => 'kim@example.com', 'password' => UserFactory::PASSWORD]);

        for ($round = 0; $round < 4; $round++) {
            $this->travel(61)->seconds();
            $login()->assertOk();
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $this->withHeaders(self::SPA)->postJson('/api/auth/two-factor-challenge', ['code' => '000000'])->assertUnprocessable();
            }
        }

        $this->travel(61)->seconds();
        $login()->assertOk();
        $this->withHeaders(self::SPA)->postJson('/api/auth/two-factor-challenge', ['code' => $this->code($secret)])->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_switching_off_needs_the_password_and_is_audited_with_mail(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->withTwoFactor($user);

        $this->actingAs($user)->withHeaders(self::SPA)->deleteJson('/api/auth/user/two-factor-authentication')->assertStatus(423);
        $this->withSession(['auth.password_confirmed_at' => time()])
            ->withHeaders(self::SPA)->deleteJson('/api/auth/user/two-factor-authentication')->assertOk();

        $this->assertFalse($user->refresh()->hasTwoFactor());
        $this->assertTrue(AuditEntry::query()->where('action', 'user.two_factor_disabled')->exists());
        Notification::assertSentTo($user, TwoFactorChangedNotification::class, fn (TwoFactorChangedNotification $mail): bool => ! $mail->enabled);
    }

    public function test_the_setting_blocks_the_api_until_two_factor_is_set_up(): void
    {
        $this->requireFor('gegevens');
        $office = User::factory()->role(Role::Office)->create();
        $editor = User::factory()->role(Role::Editor)->create();

        $this->actingAs($office)->withHeaders(self::SPA)->getJson('/api/media')
            ->assertForbidden()->assertJsonPath('code', 'two_factor_required');
        $this->withHeaders(self::SPA)->getJson('/api/user')->assertOk()
            ->assertJsonPath('two_factor_required', true)->assertJsonPath('two_factor_enabled', false);
        $this->actingAs($editor)->withHeaders(self::SPA)->getJson('/api/media')->assertOk();

        $this->withTwoFactor($office);
        $this->actingAs($office->refresh())->withHeaders(self::SPA)->getJson('/api/media')->assertOk();
    }

    public function test_only_the_setup_paths_stay_reachable_while_two_factor_is_missing(): void
    {
        $this->requireFor('iedereen');
        $user = User::factory()->create(['name' => 'Kim'])->refresh();
        $this->actingAs($user)->withHeaders(self::SPA);

        $this->patchJson('/api/account', ['name' => 'Kim de Vries'])->assertOk();
        $this->getJson('/api/auth/user/confirmed-password-status')->assertOk();
        $this->getJson('/api/gebruikers')->assertForbidden()->assertJsonPath('code', 'two_factor_required');
        // The password route is let through, so it answers with its own validation instead of the 2FA block.
        $this->putJson('/api/account/wachtwoord', [])->assertUnprocessable();
        $this->postJson('/api/account/overal-uitloggen', ['password' => UserFactory::PASSWORD])->assertSuccessful();
    }

    public function test_everyone_means_every_role(): void
    {
        $this->requireFor('iedereen');
        $editor = User::factory()->role(Role::Editor)->create();

        $this->actingAs($editor)->withHeaders(self::SPA)->getJson('/api/media')
            ->assertForbidden()->assertJsonPath('code', 'two_factor_required');
    }

    public function test_an_administrator_switches_off_two_factor_of_another_user(): void
    {
        Notification::fake();
        $admin = User::factory()->role(Role::Administrator)->create();
        $kim = User::factory()->role(Role::Office)->create();
        $this->withTwoFactor($kim);
        $path = '/api/gebruikers/'.$kim->id.'/tweestapsverificatie-uitzetten';

        $this->withHeaders(self::SPA)->postJson($path)->assertUnauthorized();
        $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA)->postJson($path)->assertForbidden();
        $this->actingAs($admin)->withHeaders(self::SPA)
            ->postJson('/api/gebruikers/'.Str::uuid().'/tweestapsverificatie-uitzetten')->assertNotFound();

        $this->withHeaders(self::SPA)->postJson($path)->assertOk()->assertJsonPath('data.two_factor_enabled', false);
        $this->assertFalse($kim->refresh()->hasTwoFactor());
        $this->assertNull($kim->two_factor_recovery_codes);
        $entry = AuditEntry::query()->where('action', 'user.two_factor_reset')->sole();
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertSame($kim->id, $entry->subject_id);
        Notification::assertSentTo($kim, TwoFactorChangedNotification::class, fn (TwoFactorChangedNotification $mail): bool => $mail->byAdministrator);

        $this->withHeaders(self::SPA)->postJson($path)->assertUnprocessable()->assertJsonValidationErrors('user');
    }

    public function test_an_administrator_cannot_reset_their_own_two_factor(): void
    {
        $admin = User::factory()->role(Role::Administrator)->create();
        $this->withTwoFactor($admin);

        $this->actingAs($admin)->withHeaders(self::SPA)->postJson('/api/gebruikers/'.$admin->id.'/tweestapsverificatie-uitzetten')
            ->assertUnprocessable()->assertJsonValidationErrors('user');
        $this->assertTrue($admin->refresh()->hasTwoFactor());
    }

    public function test_the_mail_texts(): void
    {
        $user = User::factory()->make(['name' => 'Kim']);
        $at = now()->toImmutable();

        $this->assertSame('Tweestapsverificatie aangezet', (new TwoFactorChangedNotification(true, $at))->toMail($user)->subject);
        $off = (new TwoFactorChangedNotification(false, $at, byAdministrator: true))->toMail($user);
        $this->assertSame('Tweestapsverificatie uitgezet', $off->subject);
        $this->assertStringContainsString('beheerder', (string) json_encode($off->introLines));
        $this->assertSame(['mail'], (new TwoFactorChangedNotification(true, $at))->via($user));
    }

    /** Decrypts a value Fortify stored with the app key and asserts it is a string. */
    private function decrypted(?string $value): string
    {
        $plain = decrypt((string) $value);
        $this->assertIsString($plain);

        return $plain;
    }

    public function test_a_user_blocked_between_password_and_code_does_not_get_in(): void
    {
        $user = User::factory()->create(['email' => 'kim@example.com']);
        $secret = $this->withTwoFactor($user);
        $this->withHeaders(self::SPA)->postJson('/api/auth/login', ['email' => 'kim@example.com', 'password' => UserFactory::PASSWORD])
            ->assertOk()->assertExactJson(['two_factor' => true]);

        $user->forceFill(['blocked_at' => now()])->save();

        $this->withHeaders(self::SPA)->postJson('/api/auth/two-factor-challenge', ['code' => $this->code($secret)])->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_a_session_of_a_blocked_user_is_refused(): void
    {
        $user = User::factory()->create(['blocked_at' => now()]);

        $this->actingAs($user->refresh())->withHeaders(self::SPA)->getJson('/api/user')->assertUnauthorized();
        $this->assertGuest('web');
    }
}
