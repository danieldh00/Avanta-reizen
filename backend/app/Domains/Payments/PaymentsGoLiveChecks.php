<?php

namespace App\Domains\Payments;

use App\Domains\GoLive\GoLiveCheck;
use App\Domains\GoLive\GoLiveState;
use App\Domains\Settings\SettingsService;

/**
 * Line of the payments in the go-live check: with online payment on, the key must be a live key. With a test key every
 * traveller "pays" without any money being transferred.
 */
final class PaymentsGoLiveChecks
{
    private const LABEL = 'Mollie op de live-sleutel';

    private const HREF = '/app/beheer/instellingen/betalingen/online';

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * @return list<GoLiveCheck>
     */
    public function __invoke(): array
    {
        if ($this->settings->get(PaymentSettings::MOLLIE_ENABLED) !== true) {
            return [new GoLiveCheck(self::LABEL, GoLiveState::Manual, 'Online betalen staat uit. Gaat het later aan, gebruik dan de live-sleutel.', self::HREF)];
        }
        $key = $this->settings->get(PaymentSettings::MOLLIE_KEY);

        return [GoLiveCheck::when(
            is_string($key) && str_starts_with($key, 'live_'),
            self::LABEL,
            'Online betalen staat aan met een live-sleutel.',
            'Online betalen staat aan zonder live-sleutel: betalingen zijn niet echt.',
            self::HREF,
        )];
    }
}
