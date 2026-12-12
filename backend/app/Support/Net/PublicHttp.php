<?php

namespace App\Support\Net;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;

/**
 * Outgoing calls to an address from a setting (webhook, heartbeat) without SSRF: only https, the host must resolve to
 * public addresses only, the connection is pinned to the checked address (no DNS rebinding), no redirects and a short
 * timeout. config('services.public_http.allow_private') switches the address check off for local development.
 */
class PublicHttp
{
    private const TIMEOUT_SECONDS = 5;

    public function __construct(private readonly HttpFactory $http) {}

    /**
     * A request for the URL, pinned to its checked address.
     *
     * @throws PublicUrlRejected
     */
    public function to(string $url): PendingRequest
    {
        $parts = parse_url($url);
        $host = is_array($parts) ? ($parts['host'] ?? '') : '';
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new PublicUrlRejected('Alleen een volledig https-adres zonder inloggegevens is toegestaan.');
        }
        $port = $parts['port'] ?? 443;
        $request = $this->http->timeout(self::TIMEOUT_SECONDS)->connectTimeout(self::TIMEOUT_SECONDS)->withoutRedirecting();
        if (config()->boolean('services.public_http.allow_private')) {
            return $request;
        }
        $address = $this->publicAddress($host);

        return $request->withOptions(['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$address}"]]]);
    }

    /**
     * The first address of the host, after checking that every address is public.
     *
     * @throws PublicUrlRejected
     */
    public function publicAddress(string $host): string
    {
        $addresses = $this->resolve($host);
        if ($addresses === []) {
            throw new PublicUrlRejected('Het adres is niet te vinden.');
        }
        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new PublicUrlRejected('Het adres wijst naar een intern netwerk.');
            }
        }

        return str_contains($addresses[0], ':') ? '['.$addresses[0].']' : $addresses[0];
    }

    /**
     * @return list<string>
     */
    protected function resolve(string $host): array
    {
        $host = trim($host, '[]');
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        $addresses = [];
        foreach ($records === false ? [] : $records as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($address)) {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }
}
