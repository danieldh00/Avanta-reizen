<?php

namespace App\Domains\Monitoring;

use App\Domains\Settings\SettingField;
use App\Domains\Settings\SettingGroup;
use App\Domains\Settings\SettingSection;
use App\Domains\Settings\SettingType;

/**
 * Instellingen > Systeem: the monitoring and the log book. The same settings and defaults as the current app
 * (app/src/beheer/instellingen/systeem.js), without the back-up threshold (BackupCheck has a fixed one).
 */
final class MonitoringSettings
{
    public const ENABLED = 'monitor_enabled';

    public const EMAIL = 'monitor_email';

    public const WEBHOOK_URL = 'monitor_webhook_url';

    public const HEARTBEAT_URL = 'monitor_heartbeat_url';

    public const REPEAT_HOURS = 'monitor_repeat_hours';

    public const DISK_MIN_PERCENT = 'monitor_disk_min_percent';

    public const ERRORS_PER_HOUR = 'monitor_errors_per_hour';

    public const LOG_RETENTION_DAYS = 'log_retention_days';

    /** Empty (keep the stored secret) or a full https address without credentials; PublicHttp checks the host itself. */
    private const HTTPS_ADDRESS = '~^(https://[^\s/?#@]+([/?#]\S*)?)?$~i';

    public static function group(): SettingGroup
    {
        return new SettingGroup('systeem', 'Systeem', 90, [
            new SettingSection(
                'bewaking',
                'Bewaking',
                'Elke vijf minuten controleert de app de wachtrij, de planner, de mail, de schijfruimte, de back-up, de kluis, het aantal fouten en het opschonen. Een probleem opent een incident en geeft één melding per ronde aan het meldadres en de webhook; is het opgelost, dan volgt ook een melding. Meldingen bevatten nooit persoonsgegevens. De stand staat onder Beheer > Systeem.',
                [
                    new SettingField(self::ENABLED, SettingType::Boolean, 'Bewaking aan', true, 'Elke vijf minuten controleren en bij een probleem een melding sturen. Uit = geen incidenten, geen meldingen en geen heartbeat.'),
                    new SettingField(self::EMAIL, SettingType::Email, 'Meldadres voor de bewaking', '', 'Leeg = het e-mailadres van kantoor (E-mail > Meldingen aan kantoor). Werkt alleen met een ingestelde mailserver.', max: 200),
                    new SettingField(self::WEBHOOK_URL, SettingType::Secret, 'Webhook-URL', '', 'Optioneel: elke melding gaat ook als JSON (met de velden text en content) naar dit https-adres, bijvoorbeeld een kanaal in Teams, Slack, Discord of ntfy. Alleen een adres op internet. Staat versleuteld opgeslagen.', max: 500, pattern: self::HTTPS_ADDRESS, patternMessage: 'Vul een volledig https-adres in, zonder inloggegevens.'),
                    new SettingField(self::HEARTBEAT_URL, SettingType::Secret, 'Heartbeat-URL', '', 'Optioneel: dit https-adres wordt elke vijf minuten aangeroepen zolang er geen ernstig incident open staat (bijvoorbeeld Healthchecks.io of Uptime Kuma). Blijft de aanroep weg, dan waarschuwt die dienst; ook als de hele server plat ligt. Staat versleuteld opgeslagen.', max: 500, pattern: self::HTTPS_ADDRESS, patternMessage: 'Vul een volledig https-adres in, zonder inloggegevens.'),
                    new SettingField(self::REPEAT_HOURS, SettingType::Integer, 'Herinnering na (uur)', 24, 'Zolang een incident open staat, volgt na zoveel uur een herinnering. 0 = geen herinnering.', min: 0, max: 168),
                    new SettingField(self::DISK_MIN_PERCENT, SettingType::Integer, 'Minimale vrije schijfruimte (%)', 10, 'Onder dit percentage een ernstig incident, onder het dubbele een waarschuwing.', min: 1, max: 50),
                    new SettingField(self::ERRORS_PER_HOUR, SettingType::Integer, 'Fouten per uur', 20, 'Een waarschuwing vanaf zoveel fouten in het logboek in één uur. 0 = niet controleren.', min: 0, max: 10000),
                ],
            ),
            new SettingSection(
                'logboek',
                'Logboek',
                'Waarschuwingen en fouten van de app staan in het logboek (Beheer > Logboek), zonder persoonsgegevens.',
                [
                    new SettingField(self::LOG_RETENTION_DAYS, SettingType::Integer, 'Logboek bewaren (dagen)', 30, 'Oudere regels verdwijnen bij het nachtelijke opschonen.', min: 1, max: 365),
                ],
            ),
        ]);
    }
}
