<?php

namespace App\Domains\Trips;

use App\Domains\Settings\SettingField;
use App\Domains\Settings\SettingGroup;
use App\Domains\Settings\SettingSection;
use App\Domains\Settings\SettingType;

/**
 * Instellingen > Reizen: the default number of places of a new trip, as in the current app (tripDefaultCapacity).
 */
final class TripSettings
{
    public const DEFAULT_CAPACITY = 'trip_default_capacity';

    public static function group(): SettingGroup
    {
        return new SettingGroup('reizen', 'Reizen', 40, [
            new SettingSection('plaatsen', 'Plaatsen', 'Het aantal plaatsen dat een nieuwe reis vooraf krijgt.', [
                new SettingField(self::DEFAULT_CAPACITY, SettingType::Integer, 'Plaatsen bij een nieuwe reis', 15,
                    'Normaal hooguit 15 deelnemers per reis; per reis aan te passen.', required: true, min: 0, max: 10000),
            ]),
        ]);
    }
}
