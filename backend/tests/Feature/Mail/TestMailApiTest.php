<?php

namespace Tests\Feature\Mail;

use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * POST /api/e-mail/testmail: rights, the advice when nothing is set or the server refuses, the layout and the audit.
 */
class TestMailApiTest extends TestCase
{
    use ConfiguresMail;
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private function administrator(): User
    {
        return User::factory()->role(Role::Administrator)->create(['email' => 'beheer@example.org']);
    }

    public function test_the_test_mail_needs_a_session_and_the_right_systeem(): void
    {
        $this->withHeaders(self::SPA_ORIGIN)->postJson('/api/e-mail/testmail')->assertUnauthorized();
        $office = User::factory()->role(Role::Office)->create();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/e-mail/testmail')->assertForbidden();
    }

    public function test_without_settings_the_answer_says_what_to_fill_in(): void
    {
        $factory = $this->fakeSmtp();
        $this->actingAs($this->administrator())->withHeaders(self::SPA_ORIGIN)->postJson('/api/e-mail/testmail')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Vul eerst de mailserver en het e-mailadres van de afzender in en sla ze op.');
        $this->assertSame([], $factory->sent);
    }

    public function test_the_test_mail_goes_out_at_once_with_the_layout(): void
    {
        $factory = $this->fakeSmtp();
        $this->configureMailServer();
        $this->saveMailSettings('mail-opmaak', ['mail_header_color' => '#1f4e79', 'mail_footer_text' => "Avanta Reizen\nPostbus 1 <b>"]);
        $admin = $this->administrator();

        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/e-mail/testmail')
            ->assertOk()
            ->assertJsonPath('message', 'Testmail verstuurd naar beheer@example.org. Kijk ook in de map met ongewenste mail.');

        $this->assertCount(1, $factory->sent);
        $message = $factory->sent[0]['message'];
        $this->assertInstanceOf(Email::class, $message);
        $this->assertSame('beheer@example.org', $message->getTo()[0]->getAddress());
        $this->assertSame('Testmail van Avanta Reizen', $message->getSubject());
        $html = (string) $message->getHtmlBody();
        $this->assertStringContainsString('cid:avanta-logo.png', $html);
        $this->assertStringContainsString('background-color: #1f4e79', $html);
        $this->assertStringContainsString('Avanta Reizen<br>Postbus 1 &lt;b&gt;', $html);
        $this->assertStringContainsString('Postbus 1 <b>', (string) $message->getTextBody());
        $this->assertCount(1, $message->getAttachments());

        $entry = AuditEntry::query()->where('action', 'mail.test_sent')->sole();
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertSame([], $entry->metadata);
    }

    public function test_another_address_can_be_given_and_must_be_valid(): void
    {
        $factory = $this->fakeSmtp();
        $this->configureMailServer();
        $admin = $this->administrator();

        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/e-mail/testmail', ['to' => 'geen-adres'])
            ->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/e-mail/testmail', ['to' => 'Collega@Example.org'])
            ->assertOk();
        $message = $factory->sent[0]['message'];
        $this->assertInstanceOf(Email::class, $message);
        $this->assertSame('collega@example.org', $message->getTo()[0]->getAddress());
    }

    public function test_a_refused_login_gives_advice_without_the_server_reply(): void
    {
        $this->fakeSmtp(new UnexpectedResponseException('Expected response code "235" but got code "535", with message "535 5.7.3 Authentication unsuccessful for kantoor@avantareizen.nl".', 535));
        $this->configureMailServer();

        $response = $this->actingAs($this->administrator())->withHeaders(self::SPA_ORIGIN)->postJson('/api/e-mail/testmail')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'De mailserver weigert de gebruikersnaam of het wachtwoord. Bij Microsoft 365 of Gmail is vaak een app-wachtwoord nodig.');
        $this->assertStringNotContainsString('kantoor@', (string) $response->getContent());
        $this->assertSame(1, AuditEntry::query()->where('action', 'mail.test_failed')->count());
    }

    public function test_an_unreachable_server_and_a_private_host_give_advice(): void
    {
        $this->fakeSmtp(new TransportException('Connection could not be established with host "8.8.8.8:587": stream_socket_client(): Unable to connect'));
        $this->configureMailServer();
        $admin = $this->administrator();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/e-mail/testmail')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'De mailserver is niet bereikbaar. Controleer de servernaam en de poort (587 met STARTTLS, 465 met SSL/TLS of 25 voor een connector).');

        $this->configureMailServer(['mail_host' => '192.168.1.20']);
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/e-mail/testmail')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'De mailserver 192.168.1.20 wijst naar een intern netwerkadres. De app verstuurt alleen via een mailserver op internet.');
    }

    public function test_the_test_mail_is_throttled_per_user(): void
    {
        $this->fakeSmtp();
        $this->configureMailServer();
        $admin = $this->administrator();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/e-mail/testmail')->assertOk();
        }
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/e-mail/testmail')->assertTooManyRequests();
    }
}
