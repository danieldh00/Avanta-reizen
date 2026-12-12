<?php

namespace App\Domains\Identity;

use App\Domains\Captcha\CaptchaSettings;
use App\Domains\Settings\SettingField;
use App\Domains\Settings\SettingGroup;
use App\Domains\Settings\SettingSection;
use App\Domains\Settings\SettingType;

/**
 * Instellingen > Toegang en beveiliging: who must use two-factor authentication, and the captcha on public forms (its
 * section comes from the Captcha domain). The same settings and choices as the current app
 * (app/src/beheer/instellingen/toegang-en-beveiliging.js); two-factor stays "niemand" until the go-live.
 */
final class SecuritySettings
{
    public const TWO_FACTOR_REQUIRED_FOR = 'two_factor_required_for';

    public static function group(): SettingGroup
    {
        return new SettingGroup('toegang', 'Toegang en beveiliging', 30, [
            new SettingSection(
                'tweestaps',
                'Tweestapsverificatie',
                'Na het wachtwoord vraagt het CRM een code uit een authenticator-app (bijv. Microsoft Authenticator of Google Authenticator). Een geraden of gelekt wachtwoord is dan niet genoeg om in te loggen. Standaard is het optioneel: ieder zet het zelf aan onder Mijn account; hier kun je het verplicht maken. Kan iemand niet meer bij de app (toestel kwijt), dan zet een beheerder de tweestapsverificatie van die gebruiker uit onder Gebruikers.',
                [
                    new SettingField(
                        self::TWO_FACTOR_REQUIRED_FOR,
                        SettingType::Choice,
                        'Tweestapsverificatie verplicht voor',
                        'niemand',
                        'Wie het verplicht heeft, kan na het inloggen pas verder als het is ingesteld. Wie het zelf heeft aangezet, geeft bij het inloggen altijd de code.',
                        choices: [
                            'niemand' => 'Niemand (optioneel: ieder zet het zelf aan)',
                            'gegevens' => 'Rollen met toegang tot bijzondere gegevens (beheerder, kantoor, reisleider)',
                            'iedereen' => 'Iedereen',
                        ],
                    ),
                ],
            ),
            CaptchaSettings::section(),
        ]);
    }
}
