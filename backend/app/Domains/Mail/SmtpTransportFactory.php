<?php

namespace App\Domains\Mail;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Builds the SMTP connection for one message from the current settings. Always encrypted: SSL/TLS from the start
 * (port 465) or STARTTLS that must succeed, with a verified certificate and at least TLS 1.2. Credentials only in SMTP
 * mode; a connector never logs in.
 */
class SmtpTransportFactory
{
    private const TIMEOUT_SECONDS = 15;

    public function create(MailServer $server): TransportInterface
    {
        $transport = new EsmtpTransport($server->host, $server->port, $server->implicitTls);
        $transport->setRequireTls(! $server->implicitTls);
        $localDomain = config('mail.mailers.smtp.local_domain');
        if (is_string($localDomain) && $localDomain !== '') {
            $transport->setLocalDomain($localDomain);
        }
        if ($server->logsIn()) {
            $transport->setUsername($server->username);
            $transport->setPassword($server->password);
        }
        $stream = $transport->getStream();
        if ($stream instanceof SocketStream) {
            $stream->setTimeout(self::TIMEOUT_SECONDS);
            $stream->setStreamOptions(['ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $server->host,
                'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
            ]]);
        }

        return $transport;
    }
}
