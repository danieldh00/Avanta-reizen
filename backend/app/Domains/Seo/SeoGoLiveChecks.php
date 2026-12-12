<?php

namespace App\Domains\Seo;

use App\Domains\GoLive\GoLiveCheck;
use App\Domains\Settings\SettingsService;

/**
 * Go-live lines for findability: the base address is the production domain, and search engines are let in as the
 * very last step.
 */
final class SeoGoLiveChecks
{
    public const PRODUCTION_HOST = 'www.avantareizen.nl';

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * @return list<GoLiveCheck>
     */
    public function __invoke(): array
    {
        $host = parse_url((string) $this->settings->get(SeoSettings::SITE_URL), PHP_URL_HOST);
        $host = is_string($host) ? strtolower($host) : '';
        $href = '/app/beheer/instellingen/vindbaarheid/zoekmachines';

        return [
            GoLiveCheck::when(
                $host === self::PRODUCTION_HOST,
                'Basisadres is het productiedomein',
                'https://'.self::PRODUCTION_HOST,
                'Nu '.($host !== '' ? $host : 'ongeldig').'; zet het op de dag van de overstap op https://'.self::PRODUCTION_HOST.'.',
                $href,
            ),
            GoLiveCheck::when(
                $this->settings->get(SeoSettings::INDEXING) === true,
                'Zoekmachines toegelaten (als laatste stap)',
                'Aan.',
                'Uit (noindex). Pas aanzetten als de DNS om is en de rooktest goed is.',
                $href,
            ),
        ];
    }
}
