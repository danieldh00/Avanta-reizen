<?php

namespace App\Domains\Settings;

use App\Domains\GoLive\GoLiveCheck;

/**
 * Go-live line of Organisatie: the "in ontwikkeling" banner is off.
 */
final class OrganisationGoLiveChecks
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * @return list<GoLiveCheck>
     */
    public function __invoke(): array
    {
        return [GoLiveCheck::when(
            $this->settings->get(OrganisationSettings::DEV_BANNER) !== true,
            'Balk "in ontwikkeling" uit',
            'Uit.',
            'De balk staat nog bovenaan de publieke site.',
            '/app/beheer/instellingen/organisatie/ontwikkeling',
        )];
    }
}
