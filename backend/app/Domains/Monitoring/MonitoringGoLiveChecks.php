<?php

namespace App\Domains\Monitoring;

use App\Domains\GoLive\GoLiveCheck;
use App\Domains\Settings\SettingsService;

/**
 * Lines of the monitoring in the go-live check: switched on, somebody hears about a problem, an outside service notices
 * when the whole server is down, and nothing serious is open. The back-up is one of the checks of the monitoring.
 */
final class MonitoringGoLiveChecks
{
    private const SETTINGS = '/app/beheer/instellingen/systeem/bewaking';

    private const SYSTEM = '/app/beheer/systeem';

    public function __construct(private readonly SettingsService $settings, private readonly MonitorRunner $runner) {}

    /**
     * @return list<GoLiveCheck>
     */
    public function __invoke(): array
    {
        $address = $this->text(MonitoringSettings::EMAIL) !== '' || $this->text('notify_email') !== '';
        $round = $this->runner->lastRound();
        $serious = MonitorIncident::query()->whereNull('closed_at')->where('severity', 'error')->count();
        $backup = null;
        foreach ($round['checks'] ?? [] as $check) {
            $backup = $check['key'] === 'back-up' ? $check : $backup;
        }

        return [
            GoLiveCheck::when($this->settings->get(MonitoringSettings::ENABLED) === true, 'Bewaking aan', 'De bewaking controleert elke vijf minuten.', 'De bewaking staat uit: storingen worden niet gemeld.', self::SETTINGS),
            GoLiveCheck::when($address, 'Meldadres voor storingen', 'Er is een meldadres.', 'Geen meldadres voor de bewaking en geen adres van kantoor.', self::SETTINGS),
            GoLiveCheck::when($this->text(MonitoringSettings::HEARTBEAT_URL) !== '', 'Heartbeat naar een externe dienst', 'Ingesteld.', 'Niet ingesteld: niemand merkt het als de hele server plat ligt.', self::SETTINGS),
            GoLiveCheck::when(
                $round !== null && ! $round['outdated'] && $serious === 0,
                'Bewaking zonder ernstige problemen',
                'De laatste controle was in orde.',
                $serious > 0 ? 'Er staat een ernstig probleem open.' : 'Er is geen recente controle geweest: draait de planner?',
                self::SYSTEM,
            ),
            GoLiveCheck::when($backup !== null && $backup['state'] === CheckState::Ok->value, 'Back-up en hersteltest', $backup['message'] ?? '', $backup['message'] ?? 'Nog niet gecontroleerd.', self::SYSTEM),
        ];
    }

    private function text(string $key): string
    {
        $value = $this->settings->get($key);

        return is_string($value) ? $value : '';
    }
}
