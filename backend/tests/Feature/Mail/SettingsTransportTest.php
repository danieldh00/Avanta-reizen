<?php

namespace Tests\Feature\Mail;

use App\Domains\Mail\MailHostGuard;
use App\Domains\Mail\MailHostRejected;
use App\Domains\Mail\MailMode;
use App\Domains\Mail\MailServer;
use App\Domains\Mail\SettingsTransport;
use App\Domains\Mail\SmtpTransportFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * The transport "avanta": settings at the moment of sending, sender and reply address, the logo, the host guard and
 * the SMTP connection that always encrypts.
 */
class SettingsTransportTest extends TestCase
{
    use ConfiguresMail;
    use RefreshDatabase;

    private function message(): Email
    {
        return (new Email)->from('hello@example.com')->to('reiziger@example.org')->subject('Onderwerp')
            ->text('Tekst')->html('<p><img src="cid:avanta-logo.png" alt=""></p>');
    }

    public function test_without_server_or_sender_nothing_is_sent_and_the_log_names_no_address(): void
    {
        $factory = $this->fakeSmtp();
        $log = Log::spy();

        $this->assertNull($this->app->make(SettingsTransport::class)->send($this->message()));
        $this->assertSame([], $factory->servers);
        $log->shouldHaveReceived('warning')->once()->withArgs(fn (string $text): bool => ! str_contains($text, '@'));
    }

    public function test_a_message_gets_the_sender_reply_address_and_logo_from_the_settings(): void
    {
        $factory = $this->fakeSmtp();
        $this->configureMailServer(['mail_from_name' => 'Kantoor Avanta', 'mail_reply_to' => 'antwoord@avantareizen.nl']);

        $message = $this->message();
        $envelope = new Envelope(new Address('hello@example.com'), [new Address('reiziger@example.org')]);
        $this->app->make(SettingsTransport::class)->send($message, $envelope);

        $this->assertCount(1, $factory->sent);
        $this->assertSame('info@avantareizen.nl', $message->getFrom()[0]->getAddress());
        $this->assertSame('Kantoor Avanta', $message->getFrom()[0]->getName());
        $this->assertSame('antwoord@avantareizen.nl', $message->getReplyTo()[0]->getAddress());
        $sentEnvelope = $factory->sent[0]['envelope'];
        $this->assertNotNull($sentEnvelope);
        $this->assertSame('info@avantareizen.nl', $sentEnvelope->getSender()->getAddress());
        $this->assertSame('reiziger@example.org', $sentEnvelope->getRecipients()[0]->getAddress());
        $this->assertSame(['avanta-logo.png'], array_map(fn ($part) => $part->getFilename(), $message->getAttachments()));

        $server = $factory->servers[0];
        $this->assertSame('8.8.8.8', $server->host);
        $this->assertSame('geheim-wachtwoord', $server->password);
        $this->assertTrue($server->logsIn());
    }

    public function test_an_existing_reply_address_is_kept_and_a_mail_without_logo_gets_no_attachment(): void
    {
        $this->fakeSmtp();
        $this->configureMailServer(['mail_reply_to' => 'antwoord@avantareizen.nl']);
        $message = (new Email)->from('a@example.com')->to('b@example.org')->replyTo('eigen@example.org')->text('x')->html('<p>x</p>');

        $this->app->make(SettingsTransport::class)->send($message);

        $this->assertSame('eigen@example.org', $message->getReplyTo()[0]->getAddress());
        $this->assertSame([], $message->getAttachments());
    }

    public function test_a_connector_never_logs_in(): void
    {
        $server = new MailServer(MailMode::Connector, 'avanta.mail.protection.outlook.com', 25, false, 'iemand', 'geheim', 'Avanta', 'info@avantareizen.nl', '');
        $this->assertFalse($server->logsIn());

        $transport = (new SmtpTransportFactory)->create($server, '52.101.0.1');
        $this->assertInstanceOf(EsmtpTransport::class, $transport);
        $this->assertSame('', $transport->getUsername());
    }

    public function test_smtp_requires_tls_and_logs_in_with_the_saved_credentials(): void
    {
        $server = new MailServer(MailMode::Smtp, 'smtp.office365.com', 587, false, 'kantoor@avantareizen.nl', 'geheim', 'Avanta', 'info@avantareizen.nl', '');
        $transport = (new SmtpTransportFactory)->create($server, '2603:1026::1');
        $this->assertInstanceOf(EsmtpTransport::class, $transport);
        $this->assertSame('kantoor@avantareizen.nl', $transport->getUsername());
        $this->assertSame('geheim', $transport->getPassword());
        $this->assertTrue((new \ReflectionProperty(EsmtpTransport::class, 'requireTls'))->getValue($transport));
        // Connects to the checked address, verifies the certificate against the host name.
        $stream = $transport->getStream();
        $this->assertInstanceOf(SocketStream::class, $stream);
        $this->assertSame('[2603:1026::1]', $stream->getHost());
        $ssl = $stream->getStreamOptions()['ssl'] ?? null;
        $this->assertIsArray($ssl);
        $this->assertSame('smtp.office365.com', $ssl['peer_name']);
    }

    public function test_the_guard_refuses_private_and_reserved_addresses(): void
    {
        $guard = new MailHostGuard;
        foreach (['127.0.0.1', '10.1.2.3', '192.168.1.10', '172.16.0.1', '::1', '169.254.1.1', '100.64.0.1', '198.18.0.1'] as $address) {
            try {
                $guard->publicAddress($address);
                $this->fail("{$address} should be refused");
            } catch (MailHostRejected $error) {
                $this->assertStringContainsString('intern netwerkadres', $error->getMessage());
            }
        }
        $this->assertSame('8.8.8.8', $guard->publicAddress('8.8.8.8'));

        config(['mail.allow_private_hosts' => true]);
        $this->assertSame('127.0.0.1', $guard->publicAddress('127.0.0.1'));
    }

    public function test_a_host_that_does_not_resolve_is_refused(): void
    {
        $guard = new class extends MailHostGuard
        {
            protected function resolve(string $host): array
            {
                return [];
            }
        };

        $this->expectException(MailHostRejected::class);
        $guard->publicAddress('bestaat-niet.example');
    }

    public function test_the_connection_goes_to_the_address_that_was_checked(): void
    {
        // A host whose DNS answer changes (rebinding): only the first, checked answer is ever used to connect.
        $this->app->instance(MailHostGuard::class, new class extends MailHostGuard
        {
            private int $lookups = 0;

            protected function resolve(string $host): array
            {
                return $this->lookups++ === 0 ? ['8.8.8.8'] : ['127.0.0.1'];
            }
        });
        $factory = $this->fakeSmtp();
        $this->configureMailServer(['mail_host' => 'wisselend.example']);

        $this->app->make(SettingsTransport::class)->send($this->message());

        $this->assertSame(['8.8.8.8'], $factory->addresses);
        $this->assertSame('wisselend.example', $factory->servers[0]->host);
    }

    public function test_the_guard_runs_before_any_connection(): void
    {
        $factory = $this->fakeSmtp();
        $this->configureMailServer(['mail_host' => '10.0.0.5']);

        try {
            $this->app->make(SettingsTransport::class)->send($this->message());
            $this->fail('A private host must be refused.');
        } catch (MailHostRejected) {
            $this->assertSame([], $factory->servers);
        }
    }
}
