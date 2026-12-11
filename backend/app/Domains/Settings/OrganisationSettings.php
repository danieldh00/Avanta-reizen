<?php

namespace App\Domains\Settings;

/**
 * Instellingen > Organisatie: contact details, the link to the old weblog archive and the "in ontwikkeling" banner.
 * The same settings and defaults as the current app (app/src/beheer/instellingen/organisatie.js).
 */
final class OrganisationSettings
{
    public static function group(): SettingGroup
    {
        return new SettingGroup('organisatie', 'Organisatie', 20, [
            new SettingSection(
                'contact',
                'Contact en organisatie',
                'Contactgegevens in de voettekst van de site, en adres en social media voor de gegevens voor zoekmachines (JSON-LD).',
                self::contactFields(),
            ),
            new SettingSection(
                'weblog',
                'Weblog',
                'De link naar het oude blogarchief naast de tags boven het weblog.',
                [
                    new SettingField('blog_archive_label', SettingType::Text, 'Tekst van de link naar het oude blogarchief', 'Bekijk blog archief', 'Staat naast de tags boven het weblog op /blog/.', required: true, max: 60),
                    new SettingField('blog_archive_url', SettingType::Url, 'Adres van het oude blogarchief', 'https://avantareizen.blogspot.com', 'Volledig https-adres; leeg = geen link naast de tags.', max: 300, pattern: '#^(https://.*)?$#', patternMessage: 'Gebruik een adres dat begint met https://.'),
                ],
            ),
            new SettingSection(
                'ontwikkeling',
                'Balk "in ontwikkeling"',
                'Een opvallende balk bovenaan de publieke site die bezoekers laat weten dat de website nog in ontwikkeling is. Wijzigingen gelden meteen.',
                [
                    new SettingField('dev_banner_enabled', SettingType::Boolean, 'Balk "Deze website is in ontwikkeling" tonen', true, 'Een balk bovenaan elke pagina van de publieke site (niet in het CRM). Zet hem uit bij go-live.'),
                    new SettingField('dev_banner_text', SettingType::Text, 'Tekst van de balk', 'Deze website is nog in ontwikkeling. Aan de inhoud kunnen nog geen rechten worden ontleend.', 'Eén regel, zonder opmaak.', required: true, max: 200),
                ],
            ),
        ]);
    }

    /**
     * @return list<SettingField>
     */
    private static function contactFields(): array
    {
        return [
            new SettingField('contact_phone', SettingType::Text, 'Telefoonnummer', '0118 638427', 'Staat in de voettekst van de site en in de gegevens voor zoekmachines.', required: true, max: 30, pattern: '/^\+?[0-9 ()-]{6,30}$/', patternMessage: 'Gebruik alleen cijfers, spaties, haakjes, een streepje en eventueel een + vooraan.'),
            new SettingField('contact_email', SettingType::Email, 'E-mailadres', 'info@avantareizen.nl', 'Staat in de voettekst van de site, in de gegevens voor zoekmachines en als meldadres in /.well-known/security.txt.', required: true, max: 200),
            new SettingField('org_street', SettingType::Text, 'Straat en huisnummer', '', 'Op de contactpagina en in de gegevens voor zoekmachines (leeg = geen adres).', max: 100),
            new SettingField('org_postal_code', SettingType::Text, 'Postcode', '', max: 7, pattern: '/^([1-9][0-9]{3} ?[A-Za-z]{2})?$/', patternMessage: 'Vul een Nederlandse postcode in, bijvoorbeeld 4331 AB.'),
            new SettingField('org_city', SettingType::Text, 'Plaats', '', max: 60),
            new SettingField('org_kvk', SettingType::Text, 'KvK-nummer', '', 'Op de contactpagina (leeg = niet tonen).', max: 8, pattern: '/^([0-9]{8})?$/', patternMessage: 'Vul de acht cijfers van het KvK-nummer in.'),
            new SettingField('social_facebook', SettingType::Url, 'Facebook-pagina', '', 'Volledig adres; komt als "sameAs" in de gegevens voor zoekmachines.', max: 200),
            new SettingField('social_instagram', SettingType::Url, 'Instagram-account', '', max: 200),
            new SettingField('social_youtube', SettingType::Url, 'YouTube-kanaal', '', max: 200),
            new SettingField('social_linkedin', SettingType::Url, 'LinkedIn-pagina', '', max: 200),
        ];
    }
}
