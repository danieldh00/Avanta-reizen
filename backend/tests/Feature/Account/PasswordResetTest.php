<?php

namespace Tests\Feature\Account;

use App\Domains\Account\PasswordChangedNotification;
use App\Domains\Account\PasswordResetController;
use App\Domains\Account\ResetPasswordNotification;
use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Tests\TestCase;

/**
 * Forgotten password: the same answer for every address, a link only for active users, and a reset that ends every
 * session and sends the security mail.
 */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const SPA = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private const PHRASE = 'regen-kano-lantaarn-17';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        // No outgoing call to the leak service in tests.
        PasswordRule::defaults(fn (): PasswordRule => PasswordRule::min(12)->max(200));
    }

    public function test_the_answer_is_the_same_for_known_unknown_and_blocked_addresses(): void
    {
        $kim = User::factory()->create(['email' => 'kim@example.com']);
        $blocked = User::factory()->create(['email' => 'jan@example.com', 'blocked_at' => now()]);

        foreach (['Kim@example.com', 'niemand@example.com', 'jan@example.com'] as $email) {
            $this->withHeaders(self::SPA)->postJson('/api/auth/wachtwoord-vergeten', ['email' => $email])
                ->assertOk()->assertJsonPath('message', PasswordResetController::SENT_MESSAGE);
        }

        Notification::assertSentTo($kim, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($kim): bool {
            $expected = rtrim(config()->string('app.url'), '/').'/wachtwoord-herstellen?token='.$notification->token;

            return $notification->url($kim) === $expected.'&email=kim%40example.com';
        });
        Notification::assertNotSentTo($blocked, ResetPasswordNotification::class);
        $this->assertSame(1, AuditEntry::query()->where('action', 'user.password_reset_requested')->count());
    }

    public function test_a_second_request_within_a_minute_sends_no_second_mail(): void
    {
        $kim = User::factory()->create(['email' => 'kim@example.com']);

        $this->withHeaders(self::SPA)->postJson('/api/auth/wachtwoord-vergeten', ['email' => 'kim@example.com'])->assertOk();
        $this->withHeaders(self::SPA)->postJson('/api/auth/wachtwoord-vergeten', ['email' => 'kim@example.com'])->assertOk();

        Notification::assertSentToTimes($kim, ResetPasswordNotification::class, 1);
    }

    public function test_the_link_sets_a_new_password_ends_sessions_and_sends_the_security_mail(): void
    {
        $kim = User::factory()->create(['email' => 'kim@example.com']);
        DB::table('sessions')->insert(['id' => 'oud', 'user_id' => $kim->id, 'payload' => '', 'last_activity' => time()]);
        $remember = $kim->getRememberToken();
        $this->withHeaders(self::SPA)->postJson('/api/auth/wachtwoord-vergeten', ['email' => 'kim@example.com']);
        $token = '';
        Notification::assertSentTo($kim, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });
        $body = ['email' => 'kim@example.com', 'token' => $token, 'password' => self::PHRASE, 'password_confirmation' => self::PHRASE];

        $this->withHeaders(self::SPA)->postJson('/api/auth/wachtwoord-herstellen', $body)->assertOk();

        $kim->refresh();
        $this->assertTrue(Hash::check(self::PHRASE, $kim->password));
        $this->assertNotSame($remember, $kim->getRememberToken());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $kim->id)->count());
        Notification::assertSentTo($kim, PasswordChangedNotification::class);
        $this->assertTrue(AuditEntry::query()->where('action', 'user.password_reset')->where('actor_id', $kim->id)->exists());
        $this->withHeaders(self::SPA)->postJson('/api/auth/wachtwoord-herstellen', $body)
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_a_wrong_token_and_a_short_password_are_refused(): void
    {
        User::factory()->create(['email' => 'kim@example.com']);

        $this->withHeaders(self::SPA)->postJson('/api/auth/wachtwoord-herstellen', [
            'email' => 'kim@example.com', 'token' => 'fout', 'password' => self::PHRASE, 'password_confirmation' => self::PHRASE,
        ])->assertUnprocessable()->assertJsonPath('errors.email.0', 'Deze link is ongeldig of verlopen. Vraag een nieuwe aan.');
        $this->withHeaders(self::SPA)->postJson('/api/auth/wachtwoord-herstellen', [
            'email' => 'kim@example.com', 'token' => 'fout', 'password' => 'kort', 'password_confirmation' => 'kort',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_the_mails_say_what_happened_in_dutch_time(): void
    {
        $kim = User::factory()->make(['name' => 'Kim', 'email' => 'kim@example.com']);

        $reset = (new ResetPasswordNotification('abc'))->toMail($kim);
        $changed = (new PasswordChangedNotification(CarbonImmutable::parse('2026-12-11 09:30', 'UTC')))->toMail($kim);

        $this->assertStringContainsString('/wachtwoord-herstellen?token=abc', (string) $reset->actionUrl);
        $this->assertSame('Je wachtwoord is gewijzigd', $changed->subject);
        $this->assertStringContainsString('11-12-2026 om 10:30', (string) json_encode($changed->introLines));
    }

    public function test_requests_are_limited(): void
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->withHeaders(self::SPA)->postJson('/api/auth/wachtwoord-vergeten', ['email' => 'kim@example.com'])->assertOk();
        }
        $this->withHeaders(self::SPA)->postJson('/api/auth/wachtwoord-vergeten', ['email' => 'kim@example.com'])->assertTooManyRequests();
    }
}
