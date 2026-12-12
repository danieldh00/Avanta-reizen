<?php

namespace Tests\Feature\Mail;

use App\Domains\Mail\MailServer;
use App\Domains\Mail\SmtpTransportFactory;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;
use Throwable;

/**
 * Stands in for the SMTP connection in tests: remembers the server and every message, or throws the given error.
 */
final class RecordingTransportFactory extends SmtpTransportFactory implements TransportInterface
{
    /** @var list<MailServer> */
    public array $servers = [];

    /** @var list<string> addresses the transport would connect to */
    public array $addresses = [];

    /** @var list<array{message: RawMessage, envelope: Envelope|null}> */
    public array $sent = [];

    public function __construct(private readonly ?Throwable $error = null) {}

    public function create(MailServer $server, string $address): TransportInterface
    {
        $this->servers[] = $server;
        $this->addresses[] = $address;

        return $this;
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): SentMessage
    {
        if ($this->error !== null) {
            throw $this->error;
        }
        $this->sent[] = ['message' => $message, 'envelope' => $envelope];

        return new SentMessage($message, $envelope ?? Envelope::create($message));
    }

    public function __toString(): string
    {
        return 'recording';
    }
}
