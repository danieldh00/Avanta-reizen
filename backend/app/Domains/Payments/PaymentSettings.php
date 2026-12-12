<?php

namespace App\Domains\Payments;

use App\Domains\Settings\SettingField;
use App\Domains\Settings\SettingGroup;
use App\Domains\Settings\SettingSection;
use App\Domains\Settings\SettingType;
use App\Domains\Settings\SettingsService;

/**
 * Instellingen > Betalingen: the terms for the deposit and the balance, as in the current app (paymentDepositDays,
 * paymentBalanceDaysBefore). The CRM calculates the due dates with them; they also apply to existing bookings.
 */
final class PaymentSettings
{
    public const DEPOSIT_DAYS = 'payment_deposit_days';

    public const BALANCE_DAYS_BEFORE = 'payment_balance_days_before';

    public static function group(): SettingGroup
    {
        return new SettingGroup('betalingen', 'Betalingen', 45, [
            new SettingSection('termijnen', 'Termijnen', 'Termijnen voor de betalingen bij een aanmelding. Het CRM rekent daarmee de vervaldatums van de aanbetaling en het restant uit en toont welke aanmeldingen te laat zijn.', [
                new SettingField(self::DEPOSIT_DAYS, SettingType::Integer, 'Aanbetaling binnen (dagen na aanmelden)', 7,
                    'Vervaldatum van de aanbetaling (aanbetaling van de reis + boekingskosten + SGR-garantie), en van het hele bedrag bij wie het totaalbedrag kiest. Geldt ook voor bestaande aanmeldingen.',
                    required: true, min: 0, max: 60),
                new SettingField(self::BALANCE_DAYS_BEFORE, SettingType::Integer, 'Restant uiterlijk (dagen vóór vertrek)', 42,
                    'Vervaldatum van het restant. Wie zich later aanmeldt, betaalt het restant op de vervaldatum van de aanbetaling. Advies: 42 dagen (6 weken).',
                    required: true, min: 0, max: 365),
            ]),
        ]);
    }

    /**
     * The current terms.
     */
    public static function terms(SettingsService $settings): PaymentTerms
    {
        return new PaymentTerms((int) $settings->get(self::DEPOSIT_DAYS), (int) $settings->get(self::BALANCE_DAYS_BEFORE));
    }
}
