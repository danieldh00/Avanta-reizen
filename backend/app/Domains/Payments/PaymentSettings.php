<?php

namespace App\Domains\Payments;

use App\Domains\Settings\SettingField;
use App\Domains\Settings\SettingGroup;
use App\Domains\Settings\SettingSection;
use App\Domains\Settings\SettingsService;
use App\Domains\Settings\SettingType;

/**
 * Instellingen > Betalingen: the terms for the deposit and the balance, as in the current app (paymentDepositDays,
 * paymentBalanceDaysBefore). The CRM calculates the due dates with them; they also apply to existing bookings.
 */
final class PaymentSettings
{
    public const DEPOSIT_DAYS = 'payment_deposit_days';

    public const BALANCE_DAYS_BEFORE = 'payment_balance_days_before';

    public const REMINDER_AUTO = 'payment_reminder_auto';

    public const REMINDER_EVERY_DAYS = 'payment_reminder_every_days';

    public const REMINDER_MAX = 'payment_reminder_max';

    public const MOLLIE_ENABLED = 'mollie_enabled';

    public const MOLLIE_KEY = 'mollie_api_key';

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
            new SettingSection('herinneringen', 'Betaalherinneringen', 'Een herinnering aan de reiziger voor een termijn die te laat is. Kantoor kan er altijd een met de hand sturen vanaf de betaalpagina; deze schakelaar regelt de dagelijkse automatische ronde. Alleen voor bevestigde aanmeldingen, nooit voor geannuleerde.', [
                new SettingField(self::REMINDER_AUTO, SettingType::Boolean, 'Automatisch herinneren aan', false, 'Elke ochtend een herinnering voor elke aanmelding met een te late termijn. Vraagt een ingestelde mailserver.'),
                new SettingField(self::REMINDER_EVERY_DAYS, SettingType::Integer, 'Hoogstens eens per (dagen)', 7, 'De tijd tussen twee automatische herinneringen voor dezelfde termijn.', required: true, min: 1, max: 60),
                new SettingField(self::REMINDER_MAX, SettingType::Integer, 'Hoogstens zoveel herinneringen per termijn', 3, 'Daarna houdt de app op; kantoor neemt het over.', required: true, min: 1, max: 10),
            ]),
            new SettingSection('online', 'Online betalen (Mollie)', 'De reiziger betaalt de aanbetaling of het restant met iDEAL via een vaste betaallink. Mollie krijgt alleen het bedrag, de referentie en de reis; nooit een naam of adres. Een geslaagde betaling komt vanzelf bij de aanmelding te staan.', [
                new SettingField(self::MOLLIE_ENABLED, SettingType::Boolean, 'Online betalen aan', false, 'Alleen met een geldige API-sleutel en een https-basisadres van de site (Instellingen > Vindbaarheid).'),
                new SettingField(self::MOLLIE_KEY, SettingType::Secret, 'Mollie API-sleutel', '', 'Uit het Mollie-dashboard (begint met test_ of live_). Staat versleuteld opgeslagen en gaat nooit naar de browser.', max: 100, pattern: '/^((test|live)_[A-Za-z0-9]{20,64})?$/', patternMessage: 'Een Mollie-sleutel begint met test_ of live_.'),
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
