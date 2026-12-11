<?php

namespace Tests\Feature\Account;

use App\Domains\Account\PasswordChangedNotification;
use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Tests\TestCase;

/**
 * Mijn account: name, password with the current one, and logging out everywhere. Only for a logged-in user.
 */
class AccountTest extends TestCase
{
    use RefreshDatabase;

    private const SPA = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private const CURRENT = 'oud-wachtwoord-van-kim';

    private const PHRASE = 'regen-kano-lantaarn-17';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        PasswordRule::defaults(fn (): PasswordRule => PasswordRule::min(12)->max(200));
    }

    private function kim(): User
    {
        return User::factory()->create(['name' => 'Kim', 'password' => self::CURRENT]);
    }

    public function test_every_route_needs_a_session(): void
    {
        $this->withHeaders(self::SPA)->patchJson('/api/account', ['name' => 'X'])->assertUnauthorized();
        $this->withHeaders(self::SPA)->putJson('/api/account/wachtwoord', [])->assertUnauthorized();
        $this->withHeaders(self::SPA)->postJson('/api/account/overal-uitloggen')->assertUnauthorized();
    }

    public function test_the_name_can_be_changed(): void
    {
        $kim = $this->kim();

        $this->actingAs($kim)->withHeaders(self::SPA)->patchJson('/api/account', ['name' => '  Kim de Vries '])
            ->assertOk()->assertJsonPath('data.name', 'Kim de Vries');
        $this->actingAs($kim)->withHeaders(self::SPA)->patchJson('/api/account', ['name' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->assertSame('Kim de Vries', $kim->refresh()->name);
        $this->assertTrue(AuditEntry::query()->where('action', 'account.updated')->exists());
    }

    public function test_changing_the_password_needs_the_current_one(): void
    {
        $kim = $this->kim();

        $this->actingAs($kim)->withHeaders(self::SPA)->putJson('/api/account/wachtwoord', [
            'current_password' => 'fout-wachtwoord', 'password' => self::PHRASE, 'password_confirmation' => self::PHRASE,
        ])->assertUnprocessable()->assertJsonPath('errors.current_password.0', 'Het huidige wachtwoord klopt niet.');
        $this->actingAs($kim)->withHeaders(self::SPA)->putJson('/api/account/wachtwoord', [
            'current_password' => self::CURRENT, 'password' => self::CURRENT, 'password_confirmation' => self::CURRENT,
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertTrue(Hash::check(self::CURRENT, $kim->refresh()->password));
        Notification::assertNothingSent();
    }

    public function test_a_new_password_ends_the_other_sessions_and_sends_the_security_mail(): void
    {
        $kim = $this->kim();
        DB::table('sessions')->insert(['id' => 'ander-apparaat', 'user_id' => $kim->id, 'payload' => '', 'last_activity' => time()]);
        $remember = $kim->getRememberToken();

        $this->actingAs($kim)->withHeaders(self::SPA)->putJson('/api/account/wachtwoord', [
            'current_password' => self::CURRENT, 'password' => self::PHRASE, 'password_confirmation' => self::PHRASE,
        ])->assertOk();

        $kim->refresh();
        $this->assertTrue(Hash::check(self::PHRASE, $kim->password));
        $this->assertNotSame($remember, $kim->getRememberToken());
        $this->assertSame(0, DB::table('sessions')->where('id', 'ander-apparaat')->count());
        Notification::assertSentTo($kim, PasswordChangedNotification::class);
        $this->assertTrue(AuditEntry::query()->where('action', 'user.password_changed')->exists());
        $this->actingAs($kim)->getJson('/api/user')->assertOk();
    }

    public function test_logging_out_everywhere_ends_every_session(): void
    {
        $kim = $this->kim();
        DB::table('sessions')->insert(['id' => 'ander-apparaat', 'user_id' => $kim->id, 'payload' => '', 'last_activity' => time()]);
        $remember = $kim->getRememberToken();

        $this->actingAs($kim)->withHeaders(self::SPA)->postJson('/api/account/overal-uitloggen')->assertNoContent();

        $this->assertSame(0, DB::table('sessions')->where('user_id', $kim->id)->count());
        $this->assertNotSame($remember, $kim->refresh()->getRememberToken());
        $this->assertTrue(AuditEntry::query()->where('action', 'user.logged_out_everywhere')->exists());
        $this->assertGuest('web');
    }
}
