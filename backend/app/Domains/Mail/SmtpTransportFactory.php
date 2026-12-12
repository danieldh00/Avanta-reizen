<?php

namespace App\Domains\Mail;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Builds the SMTP connection for one message from the current settings. Always encrypted: SSL/TLS from the start
 * (port 465) or STARTTLS that must succeed, with a verified certificate and at least TLS 1.2. Credentials only in SMTP
 * mode; a connector never logs in. It connects to the address that MailHostGuard checked; the certificate is still
 * verified against the configured host name.
 */
class SmtpTransportFactory
{
    private const TIMEOUT_SECONDS = 15;

    public function create(MailServer $server, string $address): TransportInterface
    {
        // An IPv6 address needs brackets in the stream URL (tcp://[::1]:587).
        $target = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? "[{$address}]" : $address;
        $transport = new EsmtpTransport($target, $server->port, $server->implicitTls);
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
