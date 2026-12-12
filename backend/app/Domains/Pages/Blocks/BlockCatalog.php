<?php

namespace App\Domains\Pages\Blocks;

/**
 * The block types of pages and blog posts, the same set as the current site. A block is
 * `{id: "b" + 12 hex, type, data: {field: value}, style: {option: choice}}`. Every type has fixed fields; every block
 * has the same style options from the house style (no free HTML or CSS). The SPA builds its editor from this catalog
 * (GET /api/blokken), so a new type or field is added here only.
 *
 * Field kinds: text (one line), textarea (plain text with lines), richtext (HTML, cleaned on save), link (path on this
 * site, https, mailto or tel), select (fixed choices, first is the default), image (library id or null), images (list of
 * library ids), youtube (address or id, stored as the 11-character id), source (a value from a list the site fills:
 * travel types, countries or FAQ categories) and repeat (up to `count` rows of sub fields; empty rows are dropped).
 *
 * @phpstan-type SubField array{name: string, label: string, kind: string, max?: int, required?: bool, choices?: array<int|string, string>}
 * @phpstan-type Field array{name: string, label: string, kind: string, max?: int, required?: bool, choices?: array<int|string, string>, source?: string, empty?: string, count?: int, fields?: list<SubField>}
 * @phpstan-type BlockType array{label: string, help: string, home_only?: bool, style_defaults?: array<string, string>, fields: list<Field>}
 */
final class BlockCatalog
{
    /** Most blocks on one page or post. */
    public const MAX_BLOCKS = 60;

    /** Most "reizen" blocks per page (each is a query on every view of the page). */
    public const MAX_TRIP_BLOCKS = 5;

    /** Most slides in the sliders of the homepage. */
    private const MAX_HOME_SLIDES = 8;

    /** Most photos in a gallery block. */
    private const MAX_GALLERY_IMAGES = 40;

    /**
     * The style options of every block with their choices (first = default). The choices become CSS classes of the
     * public site (`cms-bg--…`, `cms-width--…`, …).
     *
     * @var array<string, array{label: string, choices: array<string, string>}>
     */
    public const STYLES = [
        'achtergrond' => ['label' => 'Achtergrond', 'choices' => ['geen' => 'Geen (zoals de pagina)', 'wit' => 'Wit vlak',
            'grijs' => 'Lichtgrijs vlak', 'soil' => 'Textuur (zoals de reistypes)', 'terracotta' => 'Terracotta']],
        'breedte' => ['label' => 'Breedte', 'choices' => ['smal' => 'Smal (leesbreedte)', 'normaal' => 'Normaal (1280 px)', 'vol' => 'Volle breedte']],
        'uitlijning' => ['label' => 'Uitlijning', 'choices' => ['links' => 'Links', 'midden' => 'Gecentreerd']],
        'ruimteBoven' => ['label' => 'Ruimte boven', 'choices' => ['geen' => 'Geen', 'klein' => 'Klein', 'normaal' => 'Normaal', 'groot' => 'Groot']],
        'ruimteOnder' => ['label' => 'Ruimte onder', 'choices' => ['normaal' => 'Normaal', 'geen' => 'Geen', 'klein' => 'Klein', 'groot' => 'Groot']],
    ];

    /**
     * The block types, in the order of the "add block" menu.
     *
     * @return array<string, BlockType>
     */
    public static function types(): array
    {
        return self::content() + self::listings() + self::homepage();
    }

    /**
     * @return BlockType|null
     */
    public static function type(string $type): ?array
    {
        return self::types()[$type] ?? null;
    }

    /**
     * The default style of a block of this type.
     *
     * @return array<string, string>
     */
    public static function defaultStyle(string $type): array
    {
        $style = array_map(fn (array $option): string => (string) array_key_first($option['choices']), self::STYLES);

        return array_merge($style, self::type($type)['style_defaults'] ?? []);
    }

    /**
     * Text, photos, buttons and other content blocks.
     *
     * @return array<string, BlockType>
     */
    private static function content(): array
    {
        $buttonStyles = ['vol' => 'Terracotta', 'omlijnd' => 'Omlijnd'];

        return [
            'tekst' => ['label' => 'Tekst', 'help' => 'Lopende tekst met koppen, lijsten, links en vet/cursief.',
                'fields' => [self::field('html', 'Tekst', 'richtext', 100_000)]],
            'kop' => ['label' => 'Kop met subtitel', 'help' => 'Een sectietitel met een subtitel in hoofdletters eronder.', 'fields' => [
                self::field('titel', 'Titel', 'text', 200, true),
                self::field('subtitel', 'Subtitel', 'text', 200),
                self::select('niveau', 'Soort kop', ['h2' => 'Grote kop (sectie)', 'h3' => 'Kleine kop']),
            ]],
            'afbeelding' => ['label' => 'Afbeelding', 'help' => 'Eén foto uit de fotobibliotheek, met een bijschrift.', 'fields' => [
                self::field('foto', 'Foto', 'image'),
                self::field('bijschrift', 'Bijschrift', 'text', 300),
            ]],
            'knoppen' => ['label' => 'Knoppen', 'help' => 'Eén tot drie knoppen naast elkaar.', 'fields' => [
                self::repeat('knoppen', 'Knop', 3, [
                    self::field('tekst', 'Tekst', 'text', 60),
                    self::field('link', 'Adres', 'link', 500),
                    self::select('stijl', 'Stijl', $buttonStyles),
                ]),
            ]],
            'citaat' => ['label' => 'Citaat', 'help' => 'Een uitspraak in grote letters, met wie het zei.', 'fields' => [
                self::field('tekst', 'Citaat', 'textarea', 1000, true),
                self::field('bron', 'Wie (bron)', 'text', 120),
            ]],
            'tekst-afbeelding' => ['label' => 'Tekst met foto', 'help' => 'Tekst naast een foto uit de fotobibliotheek (op mobiel onder elkaar).',
                'style_defaults' => ['breedte' => 'normaal'], 'fields' => [
                    self::field('html', 'Tekst', 'richtext', 50_000),
                    self::field('foto', 'Foto', 'image'),
                    self::select('positie', 'Foto staat', ['rechts' => 'Rechts van de tekst', 'links' => 'Links van de tekst']),
                ]],
            'galerij' => ['label' => 'Fotogalerij', 'help' => 'Een strook foto\'s die je opzij schuift, met titel en subtitel (zoals bij een reis).', 'fields' => [
                self::field('titel', 'Titel', 'text', 200),
                self::field('subtitel', 'Subtitel', 'text', 200),
                self::field('fotos', 'Foto\'s', 'images', self::MAX_GALLERY_IMAGES),
                self::select('weergave', 'Weergave', ['tekst' => 'In de tekstkolom', 'strook' => 'Strook op volle breedte (zoals onder een reis)']),
            ]],
            'kolommen' => ['label' => 'Kolommen', 'help' => 'Twee of drie korte teksten naast elkaar, elk met een titel en eventueel een link.',
                'style_defaults' => ['breedte' => 'normaal'], 'fields' => [
                    self::repeat('kolommen', 'Kolom', 3, [
                        self::field('titel', 'Titel', 'text', 120),
                        self::field('tekst', 'Tekst', 'textarea', 1000),
                        self::field('link', 'Adres van de link', 'link', 500),
                        self::field('linktekst', 'Tekst van de link', 'text', 60),
                    ]),
                ]],
            'banner' => ['label' => 'Banner', 'help' => 'Een grote foto over de volle breedte met titel, tekst en een knop erop.',
                'style_defaults' => ['breedte' => 'vol'], 'fields' => [
                    self::field('foto', 'Foto', 'image'),
                    self::field('titel', 'Titel', 'text', 200, true),
                    self::field('tekst', 'Tekst', 'textarea', 500),
                    self::field('knoptekst', 'Tekst van de knop', 'text', 60),
                    self::field('link', 'Adres van de knop', 'link', 500),
                ]],
            'video' => ['label' => 'Video (YouTube)', 'help' => 'Een YouTube-video. Bezoekers kiezen eerst zelf of ze hem laden; pas dan maakt de browser verbinding met YouTube.', 'fields' => [
                self::field('youtube', 'YouTube-adres of -id', 'youtube', 300, true),
                self::field('titel', 'Titel (voor schermlezers en op het startvlak)', 'text', 200),
                self::field('foto', 'Startbeeld (optioneel)', 'image'),
            ]],
        ];
    }

    /**
     * Blocks that show lists from the site (FAQ, trips, travel types, destinations).
     *
     * @return array<string, BlockType>
     */
    private static function listings(): array
    {
        $which = fn (string $all): array => self::select('keuze', 'Welke', ['homepage' => 'Zoals op de homepage', 'alle' => $all]);

        return [
            'faq' => ['label' => 'Veelgestelde vragen', 'help' => 'De vragen uit de FAQ, van één categorie of alle, om uit te klappen.',
                'style_defaults' => ['breedte' => 'normaal'],
                'fields' => [['name' => 'categorie', 'label' => 'Categorie', 'kind' => 'source', 'source' => 'faq', 'empty' => 'Alle categorieën']]],
            'reizen' => ['label' => 'Reizen', 'help' => 'De komende reizen, gefilterd op reistype en/of land, als tegels of als lijst.',
                'style_defaults' => ['breedte' => 'normaal'], 'fields' => [
                    ['name' => 'type', 'label' => 'Reistype', 'kind' => 'source', 'source' => 'types', 'empty' => 'Alle reistypes'],
                    ['name' => 'land', 'label' => 'Land', 'kind' => 'source', 'source' => 'countries', 'empty' => 'Alle landen'],
                    self::select('aantal', 'Hoeveel reizen', ['6' => '6', '3' => '3', '9' => '9', '12' => '12', '24' => '24', '60' => 'Alle (max. 60)']),
                    self::select('weergave', 'Weergave', ['tegels' => 'Tegels (zoals last-minutes)', 'lijst' => 'Lijst met prijs (zoals het reisoverzicht)']),
                    self::select('beschikbaar', 'Volgeboekte reizen', ['tonen' => 'Ook tonen', 'verbergen' => 'Niet tonen']),
                ]],
            'reistypes' => ['label' => 'Reistypes', 'help' => 'De reistypes als tegels met icoon.',
                'style_defaults' => ['breedte' => 'normaal', 'achtergrond' => 'soil', 'ruimteBoven' => 'normaal'],
                'fields' => [$which('Alle reistypes met reizen')]],
            'bestemmingen' => ['label' => 'Bestemmingen', 'help' => 'De landen als fotobanners in een schuifrij.',
                'style_defaults' => ['breedte' => 'vol'], 'fields' => [$which('Alle landen met reizen')]],
        ];
    }

    /**
     * Sections of the homepage: only allowed on the page `/`, with their own background and width.
     *
     * @return array<string, BlockType>
     */
    private static function homepage(): array
    {
        $titled = function (string $button = ''): array {
            $fields = [self::field('titel', 'Titel', 'text', 120, true), self::field('subtitel', 'Subtitel', 'text', 160)];
            if ($button !== '') {
                $fields[] = self::field('knoptekst', $button, 'text', 60);
            }

            return $fields;
        };
        $slides = fn (string $help): array => self::field('fotos', $help, 'images', self::MAX_HOME_SLIDES);

        return [
            'home-slider' => ['label' => 'Slider bovenaan (homepage)', 'home_only' => true,
                'help' => 'Grote foto\'s (of een stille YouTube-video) met bovenkop, titel en knop. Dia 1 krijgt foto 1, dia 2 foto 2, enz.', 'fields' => [
                    self::repeat('dias', 'Dia', self::MAX_HOME_SLIDES, [
                        self::field('bovenkop', 'Bovenkop', 'text', 120),
                        self::field('titel', 'Titel', 'text', 120),
                        self::field('knoptekst', 'Tekst van de knop', 'text', 60),
                        self::field('link', 'Adres van de knop', 'link', 300),
                        self::field('youtube', 'YouTube-video als achtergrond (optioneel)', 'youtube', 300),
                    ]),
                    $slides('Foto\'s (in de volgorde van de dia\'s)'),
                ]],
            'home-zoekbalk' => ['label' => 'Zoekbalk "Vind jouw reis" (homepage)', 'home_only' => true,
                'help' => 'De balk met bestemming, type reis, vertrek en nieuwe reizen. Geen velden: de keuzes komen uit de reizen.', 'fields' => []],
            'home-lastminutes' => ['label' => 'Last-minutes (homepage)', 'home_only' => true, 'help' => 'De eerstvolgende reizen met plek, in tegels.',
                'fields' => $titled('Tekst van de knop naar alle reizen')],
            'home-reistypes' => ['label' => 'Reistypes (homepage)', 'home_only' => true,
                'help' => 'De reistypes met "tonen op de homepage"; staat er geen aan, dan alle met reizen.', 'fields' => $titled()],
            'home-inspiratie' => ['label' => 'Inspiratie-slider (homepage)', 'home_only' => true,
                'help' => 'Grote foto met een tekstvak, met pijlen. Dia 1 krijgt foto 1, enz.', 'fields' => [
                    self::repeat('dias', 'Dia', self::MAX_HOME_SLIDES, [
                        self::field('titel', 'Titel', 'text', 120),
                        self::field('tekst', 'Tekst', 'textarea', 600),
                    ]),
                    $slides('Foto\'s (in de volgorde van de dia\'s)'),
                ]],
            'home-bestemmingen' => ['label' => 'Bestemmingen (homepage)', 'home_only' => true,
                'help' => 'De landen met "tonen op de homepage" als fotobanners; staat er geen aan, dan alle met reizen.', 'fields' => $titled()],
            'home-blog' => ['label' => 'Blog (homepage)', 'home_only' => true, 'help' => 'De drie nieuwste berichten en het uitgelichte bericht groot.',
                'fields' => $titled('Tekst van de knop naar het weblog')],
            'home-over' => ['label' => 'Over Avanta met stempel (homepage)', 'home_only' => true,
                'help' => 'Foto met stempel en een tekst met link. De titel is de hoofdkop (h1) van de homepage.', 'fields' => [
                    self::field('titel', 'Titel', 'text', 160, true),
                    self::field('tekst', 'Tekst', 'textarea', 1200),
                    self::field('linktekst', 'Tekst van de link', 'text', 60),
                    self::field('link', 'Adres van de link', 'link', 300),
                    self::field('foto', 'Foto', 'image'),
                ]],
        ];
    }

    /**
     * @return array{name: string, label: string, kind: string, max?: int, required?: bool}
     */
    private static function field(string $name, string $label, string $kind, ?int $max = null, bool $required = false): array
    {
        $field = ['name' => $name, 'label' => $label, 'kind' => $kind];
        if ($max !== null) {
            $field['max'] = $max;
        }
        if ($required) {
            $field['required'] = true;
        }

        return $field;
    }

    /**
     * @param  array<int|string, string>  $choices
     * @return array{name: string, label: string, kind: string, choices: array<int|string, string>}
     */
    private static function select(string $name, string $label, array $choices): array
    {
        return ['name' => $name, 'label' => $label, 'kind' => 'select', 'choices' => $choices];
    }

    /**
     * @param  list<SubField>  $fields
     * @return Field
     */
    private static function repeat(string $name, string $label, int $count, array $fields): array
    {
        return ['name' => $name, 'label' => $label, 'kind' => 'repeat', 'count' => $count, 'fields' => $fields];
    }
}
