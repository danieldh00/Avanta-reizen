<?php

namespace Tests\Feature\Identity;

use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

/**
 * Logging in and out through Fortify under /api/auth, the current user, "Ingelogd blijven" and the audit trail.
 */
class LoginTest extends TestCase
{
    use RefreshDatabase;

    /** Requests come from the SPA's own origin, as Sanctum's stateful middleware expects. */
    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/inloggen'];

    public function test_a_user_logs_in_and_sees_their_own_profile(): void
    {
        $user = User::factory()->create(['email' => 'reisleider@example.com']);

        $this->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/auth/login', ['email' => 'Reisleider@Example.com', 'password' => UserFactory::PASSWORD])
            ->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->withHeaders(self::SPA_ORIGIN)->getJson('/api/user')
            ->assertOk()
            ->assertExactJson([
                'id' => $user->id,
                'name' => $user->name,
                'email' => 'reisleider@example.com',
                'role' => null,
                'role_label' => null,
                'permissions' => [],
                'trip_scoped' => false,
                'may_stay_logged_in' => true,
                'two_factor_enabled' => false,
                'two_factor_required' => false,
            ]);

        $entry = AuditEntry::query()->where('action', 'auth.login')->sole();
        $this->assertSame($user->id, $entry->actor_id);
        $this->assertSame($user->id, $entry->subject_id);
        $this->assertSame(['remember' => false], $entry->metadata);
    }

    public function test_a_wrong_password_gives_a_field_error_and_is_audited_without_the_address(): void
    {
        $user = User::factory()->create(['email' => 'kantoor@example.com']);

        $this->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/auth/login', ['email' => 'kantoor@example.com', 'password' => 'not-the-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'Het e-mailadres of het wachtwoord klopt niet.']);

        $this->assertGuest();
        $entry = AuditEntry::query()->where('action', 'auth.failed')->sole();
        $this->assertNull($entry->actor_id);
        $this->assertSame($user->id, $entry->subject_id);
        $this->assertStringNotContainsString('kantoor', (string) json_encode($entry->metadata));
    }

    public function test_an_unknown_address_is_audited_without_subject(): void
    {
        $this->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/auth/login', ['email' => 'niemand@example.com', 'password' => 'whatever-password'])
            ->assertUnprocessable();

        $entry = AuditEntry::query()->where('action', 'auth.failed')->sole();
        $this->assertNull($entry->subject_id);
        $this->assertSame(['reason' => 'invalid_credentials'], $entry->metadata);
    }

    public function test_an_unknown_address_still_checks_a_password_hash(): void
    {
        // Equal work for unknown and known addresses: the response time must not reveal which addresses exist.
        $hasher = Hash::spy();
        $hasher->shouldReceive('make')->andReturn('dummy-hash');

        $this->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/auth/login', ['email' => 'niemand@example.com', 'password' => 'whatever-password'])
            ->assertUnprocessable();

        $hasher->shouldHaveReceived('check')->once()->with('whatever-password', 'dummy-hash');
    }

    public function test_missing_fields_get_dutch_messages(): void
    {
        $this->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'E-mailadres is verplicht.', 'password' => 'Wachtwoord is verplicht.']);
    }

    public function test_login_is_limited_to_five_attempts_per_minute(): void
    {
        User::factory()->create(['email' => 'kantoor@example.com']);
        $attempt = fn () => $this->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/auth/login', ['email' => 'kantoor@example.com', 'password' => 'wrong-password-123']);

        for ($i = 0; $i < 5; $i++) {
            $attempt()->assertUnprocessable();
        }

        $attempt()->assertTooManyRequests();
    }

    public function test_remember_me_sets_a_remember_cookie_for_users_that_may_stay_logged_in(): void
    {
        User::factory()->create(['email' => 'reiziger@example.com']);

        $response = $this->withHeaders(self::SPA_ORIGIN)->postJson('/api/auth/login', [
            'email' => 'reiziger@example.com',
            'password' => UserFactory::PASSWORD,
            'remember' => true,
        ]);

        $response->assertOk();
        $this->assertNotNull($this->rememberCookie($response->headers->getCookies()));
        $this->assertSame(['remember' => true], AuditEntry::query()->where('action', 'auth.login')->sole()->metadata);
    }

    public function test_without_remember_me_there_is_no_remember_cookie(): void
    {
        User::factory()->create(['email' => 'reiziger@example.com']);

        $response = $this->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/auth/login', ['email' => 'reiziger@example.com', 'password' => UserFactory::PASSWORD]);

        $this->assertNull($this->rememberCookie($response->headers->getCookies()));
    }

    public function test_logout_ends_the_session_and_is_audited(): void
    {
        $user = User::factory()->create();
        $this->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/auth/login', ['email' => $user->email, 'password' => UserFactory::PASSWORD])
            ->assertOk();

        $this->withHeaders(self::SPA_ORIGIN)->postJson('/api/auth/logout')->assertNoContent();

        $this->assertGuest('web');
        $this->assertSame($user->id, AuditEntry::query()->where('action', 'auth.logout')->sole()->actor_id);
    }

    public function test_the_current_user_requires_a_session(): void
    {
        $this->withHeaders(self::SPA_ORIGIN)->getJson('/api/user')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_there_is_no_registration_endpoint(): void
    {
        $this->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/auth/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'p'])
            ->assertNotFound();
    }

    /**
     * @param  array<Cookie>  $cookies
     */
    private function rememberCookie(array $cookies): ?Cookie
    {
        foreach ($cookies as $cookie) {
            if (str_starts_with($cookie->getName(), 'remember_web_')) {
                return $cookie;
            }
        }

        return null;
    }
}
