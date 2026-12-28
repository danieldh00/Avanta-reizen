<?php

namespace Tests\Feature\Identity;

use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\PendingLogin;
use App\Domains\Identity\User;
use App\Domains\Identity\UserSessions;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Around the login: a lockout is audited, a login that waits for its code ends with the password it started with,
 * confirmed two-factor authentication cannot be copied or replaced, and logging in twice gives a clear answer.
 */
class LoginHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const SPA = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    /** @return array{User, string} the user and the plain two-factor secret */
    private function userWithTwoFactor(): array
    {
        $secret = app(Google2FA::class)->generateSecretKey();
        $user = User::factory()->create(['email' => 'kim@example.com']);
        $user->forceFill([
            'two_factor_secret' => encrypt($secret),
            'two_factor_recovery_codes' => encrypt(json_encode(['herstel-een'], JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return [$user->refresh(), $secret];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function send(string $url, array $data = []): TestResponse
    {
        return $this->withHeaders(self::SPA)->postJson($url, $data);
    }

    /** @return TestResponse<Response> */
    private function login(string $password = UserFactory::PASSWORD): TestResponse
    {
        return $this->send('/api/auth/login', ['email' => 'kim@example.com', 'password' => $password]);
    }

    /** @return TestResponse<Response> */
    private function challenge(string $secret): TestResponse
    {
        return $this->send('/api/auth/two-factor-challenge', ['code' => app(Google2FA::class)->getCurrentOtp($secret)]);
    }

    public function test_too_many_logins_are_audited_once_with_the_user(): void
    {
        $user = User::factory()->create(['email' => 'kim@example.com']);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->login('fout-wachtwoord')->assertUnprocessable();
        }
        $this->login('fout-wachtwoord')->assertTooManyRequests()->assertHeader('Retry-After');
        $this->login('fout-wachtwoord')->assertTooManyRequests();

        $entry = AuditEntry::query()->where('action', 'auth.lockout')->sole();
        $this->assertSame($user->id, $entry->subject_id);
        $this->assertNull($entry->actor_id);
        $this->assertStringNotContainsString('kim@', (string) json_encode($entry->metadata));
    }

    public function test_too_many_codes_are_audited(): void
    {
        [$user] = $this->userWithTwoFactor();
        $this->login()->assertOk();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->send('/api/auth/two-factor-challenge', ['code' => '000000'])->assertUnprocessable();
        }
        $this->send('/api/auth/two-factor-challenge', ['code' => '000000'])->assertTooManyRequests();

        $entry = AuditEntry::query()->where('action', 'auth.lockout')->sole();
        $this->assertSame($user->id, $entry->subject_id);
        $this->assertSame(['reason' => 'too_many_codes'], $entry->metadata);
    }

    public function test_a_list_as_email_is_refused_without_a_server_error(): void
    {
        $this->send('/api/auth/login', ['email' => ['a', 'b'], 'password' => 'x'])->assertUnprocessable();
        $this->send('/api/auth/wachtwoord-vergeten', ['email' => ['a']])->assertUnprocessable();
        $this->send('/api/reiziger/inloggen', ['email' => ['a'], 'password' => 'x'])->assertUnprocessable();
    }

    public function test_a_pending_login_ends_when_the_password_changes(): void
    {
        [$user, $secret] = $this->userWithTwoFactor();
        $this->login()->assertOk()->assertJsonPath('two_factor', true);
        $user->forceFill(['password' => 'een-heel-nieuw-wachtwoord'])->save();

        $this->challenge($secret)->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_a_pending_login_ends_with_all_sessions(): void
    {
        [$user, $secret] = $this->userWithTwoFactor();
        $this->login()->assertOk();
        app(UserSessions::class)->end($user);

        $this->challenge($secret)->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_a_pending_login_ends_after_ten_minutes(): void
    {
        [$user, $secret] = $this->userWithTwoFactor();
        $this->login()->assertOk();
        $this->travel(PendingLogin::VALID_MINUTES)->minutes();
        $this->travel(1)->seconds();
        $this->challenge($secret)->assertUnprocessable();
        $this->assertGuest();

        $this->login()->assertOk();
        $this->challenge($secret)->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    public function test_confirmed_two_factor_authentication_is_not_shown_or_replaced(): void
    {
        [$user] = $this->userWithTwoFactor();
        $before = $user->two_factor_secret;
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        $this->withHeaders(self::SPA)->getJson('/api/auth/user/two-factor-secret-key')->assertConflict();
        $this->withHeaders(self::SPA)->getJson('/api/auth/user/two-factor-qr-code')->assertConflict();
        $this->send('/api/auth/user/two-factor-authentication', ['force' => true])->assertConflict();
        $this->assertSame($before, $user->refresh()->two_factor_secret);
    }

    public function test_showing_the_recovery_codes_is_audited(): void
    {
        [$user] = $this->userWithTwoFactor();
        $this->actingAs($user)->withHeaders(self::SPA)->getJson('/api/auth/user/two-factor-recovery-codes')->assertStatus(423);
        $this->assertFalse(AuditEntry::query()->where('action', 'user.recovery_codes_viewed')->exists());

        $this->withSession(['auth.password_confirmed_at' => time()])
            ->withHeaders(self::SPA)->getJson('/api/auth/user/two-factor-recovery-codes')->assertOk()->assertExactJson(['herstel-een']);
        $this->assertSame($user->id, AuditEntry::query()->where('action', 'user.recovery_codes_viewed')->sole()->actor_id);
    }

    public function test_logging_in_while_logged_in_gives_a_conflict_in_json(): void
    {
        $user = User::factory()->create(['email' => 'kim@example.com']);
        $this->actingAs($user);
        $this->login()->assertConflict()->assertJsonPath('message', 'Je bent al ingelogd.');
    }

    public function test_an_unknown_address_costs_one_hash_check_and_no_new_hash(): void
    {
        $this->send('/api/auth/login', ['email' => 'niemand@example.com', 'password' => 'x'])->assertUnprocessable();

        $hash = Hash::spy();
        $this->send('/api/auth/login', ['email' => 'niemand@example.com', 'password' => 'x'])->assertUnprocessable();
        $this->send('/api/reiziger/inloggen', ['email' => 'niemand@example.com', 'password' => 'x'])->assertUnprocessable();
        $hash->shouldHaveReceived('check')->twice();
        $hash->shouldNotHaveReceived('make');
    }
}
