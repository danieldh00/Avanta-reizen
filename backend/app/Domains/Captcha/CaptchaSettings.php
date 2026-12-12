<?php

namespace App\Domains\Captcha;

use App\Domains\Settings\SettingField;
use App\Domains\Settings\SettingSection;
use App\Domains\Settings\SettingType;

/**
 * The section "Captcha op formulieren" in Instellingen > Toegang en beveiliging: an invisible Google reCAPTCHA v3 on
 * the public forms. The same settings and defaults as the current app (app/src/beheer/instellingen/
 * toegang-en-beveiliging.js). Without both keys, or with the switch off, nothing of Google is used.
 */
final class CaptchaSettings
{
    public const ENABLED = 'captcha_enabled';

    public const SITE_KEY = 'captcha_site_key';

    public const SECRET = 'captcha_secret';

    public const MIN_SCORE = 'captcha_min_score';

    public const ON_UNREACHABLE = 'captcha_on_unreachable';

    /** A reCAPTCHA site key: 6L followed by 38 characters. */
    public const SITE_KEY_PATTERN = '/^6L[A-Za-z0-9_-]{38}$/';

    public static function section(): SettingSection
    {
        return new SettingSection(
            'captcha',
            'Captcha op formulieren',
            'Een onzichtbare captcha (Google reCAPTCHA v3) op de openbare formulieren (contact, aanmelden, account), naast de bestaande beveiliging (honeypot, tijdcontrole en limiet). Zonder sleutels of met de schakelaar uit wordt Google niet gebruikt.',
            [
                new SettingField(self::ENABLED, SettingType::Boolean, 'Onzichtbare captcha gebruiken', false, 'Alleen met een sitesleutel en geheime sleutel. Bezoekers zien niets; Google wordt pas geladen als iemand een formulier invult.'),
                new SettingField(self::SITE_KEY, SettingType::Text, 'Sitesleutel (reCAPTCHA v3)', '', 'Uit de beheerconsole van Google reCAPTCHA (type v3, met de domeinen van de site). Begint met 6L.', max: 40, pattern: '/^(6L[A-Za-z0-9_-]{38})?$/', patternMessage: 'Een sitesleutel begint met 6L en is 40 tekens lang.'),
                new SettingField(self::SECRET, SettingType::Secret, 'Geheime sleutel', '', 'Uit dezelfde console; staat versleuteld opgeslagen en gaat nooit naar de browser.', max: 100),
                new SettingField(self::MIN_SCORE, SettingType::Choice, 'Minimale score', '0.5', 'Google geeft 0,0 (zeker een robot) tot 1,0 (zeker een mens). 0,5 is de aanbevolen start.', choices: [
                    '0.3' => '0,3 (soepel)',
                    '0.5' => '0,5 (aanbevolen)',
                    '0.7' => '0,7 (streng)',
                ]),
                new SettingField(self::ON_UNREACHABLE, SettingType::Choice, 'Als Google niet bereikbaar is', 'allow', choices: [
                    'allow' => 'Doorlaten (de andere beveiligingen blijven gelden)',
                    'block' => 'Blokkeren (bezoeker probeert het later opnieuw)',
                ]),
            ],
        );
    }
}
