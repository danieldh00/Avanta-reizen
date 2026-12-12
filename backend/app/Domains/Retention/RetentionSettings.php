<?php

namespace App\Domains\Retention;

use App\Domains\Settings\SettingField;
use App\Domains\Settings\SettingGroup;
use App\Domains\Settings\SettingSection;
use App\Domains\Settings\SettingType;

/**
 * Instellingen > Bewaartermijnen: whether the daily round runs, and the AVG retention periods of the current app
 * (app/src/beheer/instellingen/toegang-en-beveiliging.js, section "AVG en bewaartermijnen"). The periods are read by
 * the rules of the domains that hold that data (persons, bookings, contact) as those domains arrive.
 */
final class RetentionSettings
{
    public const ENABLED = 'retention_enabled';

    public const SECTION = 'avg';

    public static function group(): SettingGroup
    {
        return new SettingGroup('bewaartermijnen', 'Bewaartermijnen', 35, [
            new SettingSection(
                self::SECTION,
                'AVG en bewaartermijnen',
                'Hoe lang de app gegevens bewaart. Elke nacht ruimt de app op wat over de termijn is: verlopen sessies en links, het auditlog na 24 maanden, mislukte taken na 30 dagen en, zodra die onderdelen er zijn, persoonsgegevens volgens de termijnen hieronder. Onder het formulier zie je wat een ronde nu zou opruimen en wat eerdere rondes deden (alleen aantallen).',
                [
                    new SettingField(self::ENABLED, SettingType::Boolean, 'Persoonsgegevens elke nacht opschonen volgens de termijnen hieronder', true, 'Uitzetten alleen tijdelijk, bijv. bij een geschil of een verzoek van de toezichthouder. Verlopen sessies en links, het auditlog en mislukte taken worden altijd opgeschoond; Nu opschonen werkt altijd.'),
                    new SettingField('retention_special_months', SettingType::Integer, 'Bijzondere en paspoortgegevens wissen na terugkomst (maanden)', 1, 'Kerkgenootschap, bijzonderheden (gezondheid), noodnummer, gegevens van ouder of voogd en paspoortgegevens (de geboortedatum blijft) worden gewist zoveel maanden na de laatste reis. Een nieuwe aanmelding schuift de termijn op. Advies: 1 maand.', min: 1, max: 24),
                    new SettingField('retention_person_months', SettingType::Integer, 'Personen anonimiseren na de laatste reis of activiteit (maanden)', 24, 'Naam, adres en contactgegevens van de persoon en van de bijbehorende aanmeldingen worden gewist; de aanmeldingen zelf (reis, bedragen, status) blijven voor de boekhouding. Advies: 24 maanden.', min: 6, max: 120),
                    new SettingField('retention_cancelled_months', SettingType::Integer, 'Geannuleerde aanmeldingen zonder betaling verwijderen na (maanden)', 6, 'Een aanmelding die is geannuleerd voordat er iets is betaald, verdwijnt helemaal zoveel maanden na de annulering. Advies: 6 maanden.', min: 1, max: 84),
                    new SettingField('retention_booking_years', SettingType::Integer, 'Aanmeldingen bewaren voor de boekhouding (jaren)', 7, 'Daarna worden geanonimiseerde aanmeldingen en hun historie verwijderd. De fiscale bewaarplicht is 7 jaar.', min: 7, max: 15),
                    new SettingField('retention_contact_months', SettingType::Integer, 'Berichten via het contactformulier bewaren (maanden)', 12, 'Oudere berichten worden verwijderd. Advies: 12 maanden.', min: 1, max: 60),
                ],
            ),
        ]);
    }
}
