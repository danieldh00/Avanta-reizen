<?php

namespace Tests\Feature\Users;

use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\User;
use App\Domains\Users\InviteNotification;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Tests\TestCase;

/**
 * POST /api/auth/uitnodiging: the first password with the token from the invitation; the same answer for every
 * wrong case, and the password rules (12 characters, leak check that fails open).
 */
class AcceptInviteTest extends TestCase
{
    use RefreshDatabase;

    private const SPA = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private const PASSWORD = 'zomer-tent-kompas-42';

    protected function setUp(): void
    {
        parent::setUp();
        // No outgoing call to the leak service in tests; the rule itself is checked separately below.
        PasswordRule::defaults(fn (): PasswordRule => PasswordRule::min(12)->max(200));
    }

    /** @return array{User, string} */
    private function invitedUser(): array
    {
        $user = User::factory()->create(['email' => 'kim@example.com', 'email_verified_at' => null]);
        $broker = Password::broker('invites');
        assert($broker instanceof PasswordBroker);

        return [$user, $broker->createToken($user)];
    }

    public function test_a_reset_link_is_no_invitation(): void
    {
        $user = User::factory()->create(['email' => 'kim@example.com', 'email_verified_at' => null]);
        $broker = Password::broker('users');
        assert($broker instanceof PasswordBroker);
        $body = ['email' => 'kim@example.com', 'token' => $broker->createToken($user), 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];

        $this->withHeaders(self::SPA)->postJson('/api/auth/uitnodiging', $body)->assertUnprocessable();
    }

    public function test_an_account_in_use_keeps_its_password(): void
    {
        [$user, $token] = $this->invitedUser();
        $user->forceFill(['last_login_at' => now()])->save();
        $before = $user->refresh()->password;
        $body = ['email' => 'kim@example.com', 'token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];

        $this->withHeaders(self::SPA)->postJson('/api/auth/uitnodiging', $body)->assertUnprocessable();
        $this->assertSame($before, $user->refresh()->password);
    }

    public function test_an_invitation_works_while_someone_is_logged_in(): void
    {
        [, $token] = $this->invitedUser();
        $body = ['email' => 'kim@example.com', 'token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];

        $this->actingAs(User::factory()->create())->withHeaders(self::SPA)->postJson('/api/auth/uitnodiging', $body)->assertOk();
    }

    public function test_a_valid_token_sets_the_password_once(): void
    {
        [$user, $token] = $this->invitedUser();
        $body = ['email' => 'Kim@example.com', 'token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];

        $this->withHeaders(self::SPA)->postJson('/api/auth/uitnodiging', $body)->assertOk();

        $user->refresh();
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(AuditEntry::query()->where('action', 'user.invite_accepted')->where('actor_id', $user->id)->exists());
        $this->assertFalse($user->hasPendingInvite());
        $this->withHeaders(self::SPA)->postJson('/api/auth/uitnodiging', $body)
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'Deze link is ongeldig of verlopen. Vraag een nieuwe aan.');
    }

    public function test_setting_the_password_ends_existing_sessions(): void
    {
        [$user, $token] = $this->invitedUser();
        DB::table('sessions')->insert(['id' => 'oud', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $body = ['email' => 'kim@example.com', 'token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];

        $this->withHeaders(self::SPA)->postJson('/api/auth/uitnodiging', $body)->assertOk();

        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
    }

    public function test_wrong_token_unknown_address_and_blocked_user_get_the_same_answer(): void
    {
        [$user, $token] = $this->invitedUser();
        $message = 'Deze link is ongeldig of verlopen. Vraag een nieuwe aan.';
        $password = ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];

        $this->withHeaders(self::SPA)->postJson('/api/auth/uitnodiging', ['email' => 'kim@example.com', 'token' => 'fout'] + $password)
            ->assertUnprocessable()->assertJsonPath('errors.email.0', $message);
        $this->withHeaders(self::SPA)->postJson('/api/auth/uitnodiging', ['email' => 'niemand@example.com', 'token' => $token] + $password)
            ->assertUnprocessable()->assertJsonPath('errors.email.0', $message);

        $user->forceFill(['blocked_at' => now()])->save();
        $this->withHeaders(self::SPA)->postJson('/api/auth/uitnodiging', ['email' => 'kim@example.com', 'token' => $token] + $password)
            ->assertUnprocessable()->assertJsonPath('errors.email.0', $message);
    }

    public function test_the_password_needs_twelve_characters_and_a_confirmation(): void
    {
        [, $token] = $this->invitedUser();

        $this->withHeaders(self::SPA)->postJson('/api/auth/uitnodiging', [
            'email' => 'kim@example.com', 'token' => $token, 'password' => 'kort', 'password_confirmation' => 'kort',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->withHeaders(self::SPA)->postJson('/api/auth/uitnodiging', [
            'email' => 'kim@example.com', 'token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => 'anders-anders',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_the_default_rules_include_the_leak_check(): void
    {
        $this->refreshApplication();
        $rule = PasswordRule::defaults();

        $this->assertInstanceOf(PasswordRule::class, $rule);
        $this->assertSame(12, (fn () => $this->min)->call($rule));
        $this->assertTrue((fn () => $this->uncompromised)->call($rule));
    }

    public function test_the_invitation_mail_links_to_the_spa(): void
    {
        Notification::fake();
        $user = User::factory()->create(['name' => 'Kim']);
        $mail = (new InviteNotification('abc'))->toMail($user);

        $this->assertSame('Je account voor het CRM van Avanta Reizen', $mail->subject);
        $this->assertStringContainsString('/wachtwoord-instellen#token=abc', (string) $mail->actionUrl);
        $this->assertSame(['mail'], (new InviteNotification('abc'))->via($user));
    }
}
