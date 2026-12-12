<?php

namespace App\Domains\ParticipantLists;

use App\Domains\Settings\SettingField;
use App\Domains\Settings\SettingGroup;
use App\Domains\Settings\SettingSection;
use App\Domains\Settings\SettingType;

/**
 * Instellingen > Reisleider: the window around a departure in which a trip leader may export identity and health data
 * (same defaults as the current app: 14 days before, until the return day).
 */
final class ParticipantListSettings
{
    public const DAYS_BEFORE = 'guide_window_days_before';

    public const DAYS_AFTER = 'guide_window_days_after';

    public const MAX_DAYS = 60;

    public static function group(): SettingGroup
    {
        return new SettingGroup('reisleider', 'Reisleider', 45, [
            new SettingSection('venster', 'Venster rond het vertrek', 'Binnen dit venster kan een reisleider identiteits- en gezondheidsgegevens van de eigen deelnemers exporteren; daarbuiten alleen naam, mobiel en e-mail.', [
                new SettingField(self::DAYS_BEFORE, SettingType::Integer, 'Dagen vóór vertrek', 14,
                    'Het venster gaat zoveel dagen vóór de vertrekdatum open.', required: true, min: 0, max: self::MAX_DAYS),
                new SettingField(self::DAYS_AFTER, SettingType::Integer, 'Dagen na terugkomst', 0,
                    '0 = het venster sluit na de terugkomstdag (vertrek + duur - 1).', required: true, min: 0, max: self::MAX_DAYS),
            ]),
        ]);
    }
}
