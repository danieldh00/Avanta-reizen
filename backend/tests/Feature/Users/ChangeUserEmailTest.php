<?php

namespace Tests\Feature\Users;

use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Users\EmailChangedNotification;
use App\Domains\Users\InviteNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** PUT /api/gebruikers/{user}/e-mailadres: another login address, with everything that belonged to the old one gone. */
class ChangeUserEmailTest extends TestCase
{
    use RefreshDatabase;

    private const SPA = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    /** @return TestResponse<Response> */
    private function change(User $actor, string $id, mixed $email): TestResponse
    {
        return $this->actingAs($actor)->withHeaders(self::SPA)->putJson("/api/gebruikers/{$id}/e-mailadres", ['email' => $email]);
    }

    private function admin(): User
    {
        return User::factory()->role(Role::Administrator)->create(['email' => 'beheer@example.com']);
    }

    public function test_it_needs_a_session_the_right_and_an_existing_user(): void
    {
        $user = User::factory()->create();
        $this->withHeaders(self::SPA)->putJson("/api/gebruikers/{$user->id}/e-mailadres", ['email' => 'nieuw@example.com'])->assertUnauthorized();
        $this->change(User::factory()->role(Role::Office)->create(), $user->id, 'nieuw@example.com')->assertForbidden();
        $this->change($this->admin(), (string) Str::uuid(), 'nieuw@example.com')->assertNotFound();
    }

    public function test_the_address_changes_and_the_old_one_loses_its_sessions_and_links(): void
    {
        Notification::fake();
        $user = User::factory()->create(['name' => 'Kim', 'email' => 'oud@example.com']);
        DB::table('sessions')->insert(['id' => 'open', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('password_reset_tokens')->insert(['email' => 'oud@example.com', 'token' => 'x', 'created_at' => now()]);
        $remember = $user->getRememberToken();

        $this->change($this->admin(), $user->id, ' Nieuw@Example.com')->assertOk()
            ->assertExactJson(['data' => ['id' => $user->id, 'email' => 'nieuw@example.com', 'invite_pending' => false]]);

        $this->assertSame('nieuw@example.com', $user->refresh()->email);
        $this->assertNotSame($remember, $user->getRememberToken());
        $this->assertDatabaseMissing('sessions', ['id' => 'open']);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $entry = AuditEntry::query()->where('action', 'user.email_changed')->sole();
        $this->assertSame($user->id, $entry->subject_id);
        $this->assertStringNotContainsString('@', (string) json_encode($entry->metadata));
        Notification::assertSentOnDemand(EmailChangedNotification::class, function (EmailChangedNotification $mail, array $channels, AnonymousNotifiable $to): bool {
            $text = (string) json_encode($mail->toMail($to)->introLines);

            return $to->routes['mail'] === 'oud@example.com' && ! str_contains($text, 'nieuw@');
        });
    }

    public function test_an_open_invitation_goes_to_the_new_address(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'typfout@example.com', 'email_verified_at' => null]);
        DB::table('invite_tokens')->insert(['email' => 'typfout@example.com', 'token' => 'x', 'created_at' => now()]);

        $this->change($this->admin(), $user->id, 'goed@example.com')->assertOk()->assertJsonPath('data.invite_pending', true);

        $this->assertSame(['goed@example.com'], DB::table('invite_tokens')->pluck('email')->all());
        Notification::assertSentTo($user, InviteNotification::class);
        Notification::assertSentOnDemandTimes(EmailChangedNotification::class, 0);
    }

    public function test_a_blocked_user_with_an_open_invitation_gets_no_mail(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'typfout@example.com', 'email_verified_at' => null, 'blocked_at' => now()]);
        DB::table('invite_tokens')->insert(['email' => 'typfout@example.com', 'token' => 'x', 'created_at' => now()]);

        $this->change($this->admin(), $user->id, 'goed@example.com')->assertOk();

        $this->assertSame(0, DB::table('invite_tokens')->count());
        Notification::assertNothingSent();
    }

    public function test_wrong_addresses_are_refused(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['email' => 'kim@example.com']);
        foreach (['', 'geen-adres', 'kim@localhost', 'kim@example.c', 'BEHEER@example.com', 'kim@example.com', ['a']] as $email) {
            $this->change($admin, $user->id, $email)->assertUnprocessable()->assertJsonValidationErrors('email');
        }
        $this->assertSame('kim@example.com', $user->refresh()->email);
    }
}
