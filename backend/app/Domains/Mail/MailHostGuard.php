<?php

namespace App\Domains\Mail;

/**
 * Lets the app connect only to a mail server on a public address, like the current app: a setting can never make the
 * server talk to something inside its own network (SSRF). The host name is looked up once and the connection goes to
 * the checked address, so a second DNS answer (rebinding) cannot point it elsewhere. config('mail.allow_private_hosts')
 * switches the check off for a local mail catcher during development.
 */
class MailHostGuard
{
    /**
     * The checked address to connect to: every address of the host must be public; the first one is used. With the
     * check switched off the host name itself.
     */
    public function publicAddress(string $host): string
    {
        if (config()->boolean('mail.allow_private_hosts')) {
            return $host;
        }
        $addresses = $this->resolve($host);
        if ($addresses === []) {
            throw new MailHostRejected("De mailserver {$host} is niet te vinden. Controleer de servernaam.");
        }
        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new MailHostRejected("De mailserver {$host} wijst naar een intern netwerkadres. De app verstuurt alleen via een mailserver op internet.");
            }
        }

        return $addresses[0];
    }

    /**
     * All IPv4 and IPv6 addresses of a host name (an IP address as host is its own address).
     *
     * @return list<string>
     */
    protected function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if ($records === false) {
            return [];
        }
        $addresses = [];
        foreach ($records as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($address)) {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }
}
