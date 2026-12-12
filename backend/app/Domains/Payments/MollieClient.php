<?php

namespace App\Domains\Payments;

use App\Domains\Settings\SettingsService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * The link with Mollie (iDEAL), off by default (Instellingen > Betalingen: mollie_enabled, mollie_api_key as secret).
 * Only the fixed address https://api.mollie.com/v2, never an address from input, no redirects, ten seconds per request.
 * The key never goes to the log or the browser; errors carry a short code. Mollie reports a status change through the
 * webhook with only the payment id: the app asks for the payment itself, so the webhook body is never trusted.
 */
class MollieClient
{
    public const API_BASE = 'https://api.mollie.com/v2';

    public const KEY_PATTERN = '/^(test|live)_[A-Za-z0-9]{20,64}$/';

    public const ID_PATTERN = '/^tr_[A-Za-z0-9]{4,40}$/';

    private const TIMEOUT_SECONDS = 10;

    public function __construct(private readonly SettingsService $settings) {}

    /** Whether online payment is switched on and there is a valid key. */
    public function enabled(): bool
    {
        return $this->settings->get(PaymentSettings::MOLLIE_ENABLED) === true
            && preg_match(self::KEY_PATTERN, (string) $this->settings->get(PaymentSettings::MOLLIE_KEY)) === 1;
    }

    /**
     * Creates a payment. The description holds the reference and the term, never a name.
     *
     * @return array{id: string, checkout_url: string}
     */
    public function createPayment(int $amountCents, string $description, string $redirectUrl, string $webhookUrl, string $bookingId, string $kind, string $lineId): array
    {
        $payment = $this->call('POST', '/payments', [
            'amount' => ['currency' => 'EUR', 'value' => number_format($amountCents / 100, 2, '.', '')],
            'description' => mb_substr($description, 0, 255),
            'redirectUrl' => $redirectUrl,
            'webhookUrl' => $webhookUrl,
            'metadata' => ['bookingId' => $bookingId, 'kind' => $kind, 'lineId' => $lineId],
            'locale' => 'nl_NL',
        ]);
        $id = $payment['id'] ?? null;
        $links = $payment['_links'] ?? null;
        $checkout = is_array($links) && is_array($links['checkout'] ?? null) ? ($links['checkout']['href'] ?? null) : null;
        if (! is_string($id) || preg_match(self::ID_PATTERN, $id) !== 1 || ! is_string($checkout) || ! self::isMollieUrl($checkout)) {
            throw new MollieException('invalid_response', 'Mollie gaf geen geldig betaalscherm terug.');
        }

        return ['id' => $id, 'checkout_url' => $checkout];
    }

    public function getPayment(string $id): MolliePayment
    {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw new MollieException('invalid_id', 'Ongeldig betaal-id.');
        }
        $payment = $this->call('GET', '/payments/'.$id);
        $amount = $payment['amount'] ?? null;
        $metadata = $payment['metadata'] ?? null;
        $bookingId = is_array($metadata) ? ($metadata['bookingId'] ?? null) : null;
        $paidAt = $payment['paidAt'] ?? null;
        $lineId = is_array($metadata) ? ($metadata['lineId'] ?? null) : null;

        return new MolliePayment(
            is_string($payment['id'] ?? null) ? $payment['id'] : '',
            is_string($payment['status'] ?? null) ? $payment['status'] : '',
            is_array($amount) ? self::centsOf($amount) : null,
            is_string($paidAt) ? $paidAt : null,
            is_string($bookingId) ? $bookingId : null,
            is_string($lineId) ? $lineId : null,
        );
    }

    /**
     * An amount of Mollie ("12.50" in euros) in cents; null for another currency or an odd value.
     *
     * @param  array<array-key, mixed>  $amount
     */
    public static function centsOf(array $amount): ?int
    {
        $value = $amount['value'] ?? null;
        if (($amount['currency'] ?? null) !== 'EUR' || ! is_string($value) || preg_match('/^(\d{1,9})\.(\d{2})$/', $value, $match) !== 1) {
            return null;
        }

        return (int) $match[1] * 100 + (int) $match[2];
    }

    /** Whether an address is an https address on (a subdomain of) mollie.com, without credentials or port. */
    public static function isMollieUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return false;
        }
        $host = strtolower($parts['host'] ?? '');

        return $host === 'mollie.com' || str_ends_with($host, '.mollie.com');
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, ?array $body = null): array
    {
        if (! $this->enabled()) {
            throw new MollieException('not_configured', 'Online betalen staat uit of er is geen geldige Mollie-sleutel.');
        }
        try {
            $request = $this->request();
            $response = $method === 'POST' ? $request->post(self::API_BASE.$path, $body ?? []) : $request->get(self::API_BASE.$path);
        } catch (ConnectionException) {
            throw new MollieException('network', 'Mollie is niet bereikbaar.');
        }
        if (! $response->successful()) {
            throw new MollieException('http_'.$response->status(), 'Mollie weigert het verzoek (HTTP '.$response->status().').');
        }
        $json = $response->json();
        if (! is_array($json)) {
            throw new MollieException('invalid_response', 'Mollie gaf een onleesbaar antwoord.');
        }

        /** @var array<string, mixed> $json */
        return $json;
    }

    private function request(): PendingRequest
    {
        return Http::withToken((string) $this->settings->get(PaymentSettings::MOLLIE_KEY))
            ->acceptJson()
            ->asJson()
            ->timeout(self::TIMEOUT_SECONDS)
            ->withoutRedirecting();
    }
}
