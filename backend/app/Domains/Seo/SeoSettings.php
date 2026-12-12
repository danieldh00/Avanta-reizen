<?php

namespace App\Domains\Seo;

use App\Domains\Settings\SettingField;
use App\Domains\Settings\SettingGroup;
use App\Domains\Settings\SettingSection;
use App\Domains\Settings\SettingType;

/**
 * Instellingen > Vindbaarheid: whether search engines may index the site, the base address, titles and descriptions,
 * robots.txt, the sitemap, llms.txt and visitor statistics. The same settings, defaults and limits as the current app
 * (app/src/beheer/instellingen/vindbaarheid.js); the public site reads them through the API once it moves (2.A8).
 */
final class SeoSettings
{
    public const INDEXING = 'seo_indexing';

    public const SITE_URL = 'site_url';

    /** One line of robots.txt: a comment, or User-agent, Allow or Disallow with a value. Empty lines are allowed. */
    private const ROBOTS_LINES = '/\A(?:[ \t]*(?:#[^\n]*|(?:User-agent|Allow|Disallow):[ \t]*\S[^\n]*)?[ \t]*(?:\n|\z))*\z/i';

    /** One path per line, starting with /, without spaces; a trailing * excludes everything below it. */
    private const PATH_LINES = '/\A(?:[ \t]*(?:\/[^\s*]*\*?)?[ \t]*(?:\n|\z))*\z/';

    private const VERIFICATION_CODE = '/^([A-Za-z0-9_-]{8,100})?$/';

    private const VERIFICATION_MESSAGE = 'Alleen letters, cijfers, - en _ (de waarde van content="…").';

    public static function group(): SettingGroup
    {
        return new SettingGroup('vindbaarheid', 'Vindbaarheid', 50, [
            new SettingSection(
                'zoekmachines',
                'Zoekmachines',
                'Of zoekmachines de site mogen opnemen, het basisadres en de verificatie voor Google Search Console en Bing.',
                self::searchEngineFields(),
            ),
            new SettingSection(
                'teksten',
                'Titels en omschrijving',
                'De naam van de site, de titel van de homepage en de standaardomschrijving en -afbeelding voor zoekresultaten en social media.',
                self::textFields(),
            ),
            new SettingSection(
                'robots',
                'Robots, sitemap en llms.txt',
                "Extra regels voor robots.txt, pagina's die niet in de sitemap horen en de samenvatting voor AI-zoekmachines.",
                self::robotsFields(),
            ),
            new SettingSection(
                'statistieken',
                'Statistieken en cookies',
                'Bezoekersstatistieken met Google Analytics (GA4) en Microsoft Clarity (klik- en scrolgedrag, heatmaps en sessie-opnames). Zonder toestemming van de bezoeker wordt niets van Google of Microsoft geladen en komen er geen cookies; advertentiefuncties staan altijd uit.',
                self::analyticsFields(),
            ),
        ]);
    }

    /**
     * @return list<SettingField>
     */
    private static function searchEngineFields(): array
    {
        return [
            new SettingField(self::INDEXING, SettingType::Boolean, 'Zoekmachines mogen de site opnemen (indexeren)', false, 'Pas aanzetten bij de livegang. Uit: elke pagina krijgt noindex en robots.txt weert alle zoekmachines. Aanzetten vraagt je wachtwoord.', confirmOn: true),
            new SettingField(self::SITE_URL, SettingType::Url, 'Basisadres van de site', 'https://www.avantareizen.nl', 'Voor canonical-links, de sitemap en de gegevens voor zoekmachines. Nooit het adres uit het verzoek.', required: true, max: 200, pattern: '/^[^?#]*$/', patternMessage: 'Gebruik een adres zonder ? of #.'),
            new SettingField('google_verification', SettingType::Text, 'Google Search Console: verificatiecode', '', 'Alleen de code uit de meta-tag (content="…").', max: 100, pattern: self::VERIFICATION_CODE, patternMessage: self::VERIFICATION_MESSAGE),
            new SettingField('bing_verification', SettingType::Text, 'Bing Webmaster Tools: verificatiecode', '', max: 100, pattern: self::VERIFICATION_CODE, patternMessage: self::VERIFICATION_MESSAGE),
        ];
    }

    /**
     * @return list<SettingField>
     */
    private static function textFields(): array
    {
        return [
            new SettingField('site_name', SettingType::Text, 'Naam van de site', 'Avanta reizen', 'Achter elke paginatitel en in Open Graph.', required: true, max: 60),
            new SettingField('home_title', SettingType::Text, 'Titel van de homepage', 'Avontuurlijke groepsreizen over heel de wereld - Avanta reizen', 'Zichtbaar in zoekresultaten; ideaal 50 tot 60 tekens.', required: true, max: 90),
            new SettingField('default_description', SettingType::Textarea, 'Standaardomschrijving', 'Christelijke, avontuurlijke groepsreizen over heel de wereld: kamperen, verre reizen en reizen voor jeugd, jongeren en plussers.', "Voor pagina's zonder eigen omschrijving; ideaal 120 tot 160 tekens.", required: true, max: 300, pattern: '/\A[^\n]*\z/', patternMessage: 'Gebruik één regel.'),
            new SettingField('social_image', SettingType::Text, 'Afbeelding voor social media', '/images/logo.png', "Pad op de site (bijv. /media/foto.jpg) of een https-adres; voor pagina's zonder eigen afbeelding.", required: true, max: 300, pattern: '/^(\/(?!\/)[^\s"\'<>\\\\]*|https:\/\/[^\s"\'<>\\\\]+)$/', patternMessage: 'Gebruik een pad dat met / begint of een adres dat met https:// begint, zonder spaties.'),
        ];
    }

    /**
     * @return list<SettingField>
     */
    private static function robotsFields(): array
    {
        return [
            new SettingField('robots_extra', SettingType::Textarea, 'Extra regels voor robots.txt', '', 'Alleen als de site geïndexeerd mag worden. Eén regel per keer: User-agent, Allow, Disallow of # opmerking.', max: 2000, pattern: self::ROBOTS_LINES, patternMessage: 'Elke regel is een opmerking (#) of begint met User-agent:, Allow: of Disallow: met een waarde.'),
            new SettingField('sitemap_exclude', SettingType::Textarea, 'Uitsluiten van de sitemap', '', 'Eén pad per regel, bijv. /algemene-voorwaarden/. Eindigt een regel op *, dan valt alles daaronder weg.', max: 4000, pattern: self::PATH_LINES, patternMessage: 'Elke regel is een pad dat met / begint, zonder spaties; alleen aan het eind mag een *.'),
            new SettingField('llms_enabled', SettingType::Boolean, 'llms.txt aanbieden', true, 'Een korte samenvatting voor AI-zoekmachines op /llms.txt, alleen als de site geïndexeerd mag worden.'),
            new SettingField('llms_intro', SettingType::Textarea, 'Inleiding in llms.txt', '', 'Wie Avanta is en wat ze aanbiedt, in een paar zinnen (leeg = de standaardomschrijving).', max: 2000),
        ];
    }

    /**
     * @return list<SettingField>
     */
    private static function analyticsFields(): array
    {
        return [
            new SettingField('analytics_enabled', SettingType::Boolean, 'Google Analytics gebruiken', false, 'Alleen met een geldig meet-ID. Bezoekers krijgen eerst de keuze; zonder toestemming wordt niets van Google geladen.'),
            new SettingField('analytics_measurement_id', SettingType::Text, 'Meet-ID (GA4)', '', 'Begint met G-, te vinden in Google Analytics onder Beheer > Gegevensstromen.', max: 20, pattern: '/^(G-[A-Z0-9]{4,14})?$/i', patternMessage: 'Een meet-ID begint met G- gevolgd door 4 tot 14 letters of cijfers.'),
            new SettingField('clarity_project_id', SettingType::Text, 'Microsoft Clarity: project-ID', '', 'Leeg = Clarity uit. Te vinden in Clarity onder Settings > Overview. Laadt pas na toestemming van de bezoeker, nooit op Mijn Avanta, het aanmeldformulier, online betalen of in het CRM; formulieren worden altijd gemaskeerd.', max: 20, pattern: '/^([a-z0-9]{6,20})?$/i', patternMessage: 'Een project-ID bestaat uit 6 tot 20 letters of cijfers, zonder spaties.'),
        ];
    }
}
