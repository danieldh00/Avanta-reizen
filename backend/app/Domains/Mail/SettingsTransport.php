<?php

namespace App\Domains\Mail;

use App\Domains\Settings\SettingsService;
use Closure;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\File;
use Symfony\Component\Mime\RawMessage;

/**
 * The mail transport of the app (mailer "avanta"): reads the mail server from Instellingen > E-mail at the moment of
 * sending, sets the sender and reply address from the settings and embeds the logo of the mail layout. Without a
 * configured server or sender the message is skipped with a warning in the log (never the addresses), like the
 * current app. Connection and server errors are thrown, so the queue retries the job and finally keeps it under
 * failed jobs.
 */
final class SettingsTransport implements TransportInterface
{
    /**
     * @param  Closure(): SettingsService  $settings  resolves the settings of the current job or request
     */
    public function __construct(
        private readonly Closure $settings,
        private readonly SmtpTransportFactory $factory,
        private readonly MailHostGuard $guard,
    ) {}

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $server = $this->server();
        if (! $server->isConfigured()) {
            Log::warning('Mail niet verstuurd: geen mailserver of afzender ingesteld (Instellingen > E-mail).');

            return null;
        }
        $address = $this->guard->publicAddress($server->host);

        $sender = new Address($server->fromAddress, $server->fromName);
        if ($message instanceof Email) {
            $this->prepare($message, $sender, $server);
        }
        if ($envelope !== null) {
            $envelope = new Envelope($sender, $envelope->getRecipients());
        }

        return $this->factory->create($server, $address)->send($message, $envelope);
    }

    public function server(): MailServer
    {
        return MailServer::fromSettings(($this->settings)());
    }

    private function prepare(Email $message, Address $sender, MailServer $server): void
    {
        $message->from($sender);
        if ($server->replyTo !== '' && $message->getReplyTo() === []) {
            $message->replyTo($server->replyTo);
        }
        $html = $message->getHtmlBody();
        if (is_string($html) && str_contains($html, 'cid:'.MailLayout::LOGO_NAME) && is_file(MailLayout::logoPath())) {
            $message->addPart((new DataPart(new File(MailLayout::logoPath()), MailLayout::LOGO_NAME, 'image/png'))->asInline());
        }
    }

    public function __toString(): string
    {
        return 'avanta';
    }
}
