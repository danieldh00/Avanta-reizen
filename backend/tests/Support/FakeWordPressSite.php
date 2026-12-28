<?php

namespace Tests\Support;

use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A made-up copy of the old WordPress site for the import tests: sitemaps and the page types the import reads, with
 * invented names and a generated photo. Nothing here comes from the real site.
 */
final class FakeWordPressSite
{
    public const BASE = 'https://www.example-reizen.test';

    /** @var array<string, string|null> address => html; null = the site answers with an error */
    private static array $pages = [];

    /** @var (Closure(string): void)|null called with every address the import asks for */
    private static ?Closure $listener = null;

    /**
     * Lets a test act while the import runs (for example a change in the CRM during the download of a photo).
     *
     * @param  Closure(string): void  $listener
     */
    public static function listen(Closure $listener): void
    {
        self::$listener = $listener;
    }

    /**
     * Registers Http::fake for the site; $extra adds or replaces pages (address => html).
     *
     * @param  array<string, string>  $extra
     */
    public static function fake(array $extra = []): void
    {
        self::$pages = array_merge(self::pages(), $extra);
        self::$listener = null;
        Http::fake(function (Request $request) {
            $pages = self::$pages;
            $url = rawurldecode($request->url());
            (self::$listener ?? static fn (string $url): null => null)($url);
            if (str_ends_with($url, '/maxresdefault.jpg')) {
                return Http::response('', 404);
            }
            if (str_ends_with($url, '.jpg')) {
                return Http::response(self::jpeg(), 200, ['Content-Type' => 'image/jpeg']);
            }

            return isset($pages[$url]) ? Http::response($pages[$url], 200) : Http::response('niet gevonden', 404);
        });
    }

    /**
     * Changes the site between two runs.
     *
     * @param  array<string, string|null>  $pages  path => html, or null for a page that answers with an error
     */
    public static function change(array $pages): void
    {
        foreach ($pages as $path => $html) {
            self::$pages[self::BASE.$path] = $html;
        }
    }

    /** A JPEG made with GD. */
    public static function jpeg(): string
    {
        $width = 900;
        $height = 600;
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    /**
     * @return array<string, string>
     */
    public static function pages(): array
    {
        $b = self::BASE;
        $sitemap = fn (array $paths): string => '<?xml version="1.0"?><urlset>'.implode('', array_map(fn (mixed $p): string => '<url><loc>'.$b.(is_string($p) ? $p : '').'</loc></url>', $paths)).'</urlset>';

        return [
            "{$b}/sitemap_index.xml" => '<sitemapindex>'.implode('', array_map(fn (string $kind): string => "<sitemap><loc>{$b}/{$kind}-sitemap.xml</loc></sitemap>", ['guide', 'journey', 'faq-category', 'journey-category', 'category', 'post_tag', 'page', 'post'])).'</sitemapindex>',
            "{$b}/guide-sitemap.xml" => $sitemap(['/reisleider/', '/reisleider/jan-proef/']),
            "{$b}/journey-sitemap.xml" => $sitemap(['/reis/', '/reis/8-dagen-noorwegen/', '/reis/±8-dagen-noorwegen/', '/reis/zonder-datum/']),
            "{$b}/faq-category-sitemap.xml" => $sitemap(['/faq-categorie/bagage/']),
            "{$b}/journey-category-sitemap.xml" => $sitemap(['/reis-categorie/noorwegen/', '/reis-categorie/hostel/', '/reis-categorie/bestemming/']),
            "{$b}/category-sitemap.xml" => $sitemap(['/category/reisverslagen/']),
            "{$b}/post_tag-sitemap.xml" => $sitemap(['/tag/citytrip/']),
            "{$b}/page-sitemap.xml" => $sitemap(['/', '/over-ons/', '/over-ons/team/', '/blog/']),
            "{$b}/post-sitemap.xml" => $sitemap(['/winter-fotochallenge/', '/Zonder Titel/']),
            "{$b}/" => self::home(),
            "{$b}/over-ons/" => '<html><body class="page-id-77"><div class="page-header"><div class="page-header__pretitle">Wie</div><h1 class="page-header__title">Over ons</h1></div><div class="page-introduction"><p>Wij reizen.</p></div><div class="page-content"><div class="page-content__text"><p>Welkom <a href="'.$b.'/over-ons/team/">team</a></p></div></div><div class="page-gallery"><div class="section__title">Sfeer</div><img src="'.$b.'/app/uploads/2018/09/een.jpg"></div></body></html>',
            "{$b}/over-ons/team/" => '<html><body class="page-id-78"><h1 class="page-header__title">Team</h1><div class="page-content"><div class="page-content__text"><p>Het team</p></div></div></body></html>',
            "{$b}/winter-fotochallenge/" => '<html><head><meta property="article:published_time" content="2026-04-21T12:52:24+00:00"></head><body class="postid-500"><div class="page-header"><div class="page-header__image" style="background-image: url('.$b.'/app/uploads/2018/09/post.jpg)"></div><h1 class="page-header__title">Winter fotochallenge</h1></div><div class="page-introduction"><p>Doe mee</p></div><div class="page-content"><div class="page-content__text"><p>Maak mooie foto\'s.</p></div></div><a rel="category tag" href="'.$b.'/category/reisverslagen/">Reisverslagen</a></body></html>',
            "{$b}/Zonder Titel/" => '<html><body class="postid-501"><div class="page-content"><p>x</p></div></body></html>',
            "{$b}/reisleider/" => self::archive('Reisleiders', 'Ontmoet onze reisleiders', '<div class="grid archive archive--guide"><a href="'.$b.'/reisleider/jan-proef/" class="post-teaser"></a></div>'),
            "{$b}/reis/" => self::archive('Reizen', 'Ons aanbod'),
            "{$b}/blog/" => self::archive('Blog', 'Verhalen', '<div class="featured-post"><a class="post-teaser" href="'.$b.'/winter-fotochallenge/"></a></div>'),
            "{$b}/faq/" => self::archive('FAQ', 'Vragen'),
            "{$b}/aanmelden/" => self::archive('Aanmelden', ''),
            "{$b}/reisleider/jan-proef/" => '<html><body class="postid-269"><div class="page-header"><div class="page-header__image" style="background-image: url('.$b.'/app/uploads/2018/11/kop.jpg);"></div><h1 class="page-header__title">Jan</h1></div>
                <h2 class="guide__surname">Proef</h2><span class="guide__city">Gouda</span><span class="guide__year">2012</span><div class="guide__quote">`Mooi`</div>
                <span class="guide__featured-image"><img src="'.$b.'/app/uploads/2018/11/portret.jpg"></span><span class="guide__image"><img src="'.$b.'/app/uploads/2018/11/tweede.jpg"></span>
                <div class="page-content"><div class="page-content__text"><p>Over <a href="'.$b.'/reis/8-dagen-noorwegen/">een reis</a></p><script>x()</script></div></div>
                <div class="page-gallery"><div class="section__title">Foto\'s</div><img src="'.$b.'/app/uploads/2018/11/een.jpg"><img src="'.$b.'/app/uploads/2018/11/twee.jpg"></div></body></html>',
            "{$b}/reis/8-dagen-noorwegen/" => self::trip(1001, '8 dagen Noorwegen', '15-02-2030', 'jan-proef'),
            "{$b}/reis/±8-dagen-noorwegen/" => self::trip(1002, '8 dagen Noorwegen (nieuw)', '22-02-2030', 'jan-proef'),
            "{$b}/reis/zonder-datum/" => self::trip(1003, 'Reis zonder datum', '', 'jan-proef'),
            "{$b}/faq-categorie/bagage/" => '<html><body class="term-52"><h1 class="page-header__title">Bagage</h1><article class="faq"><h2 class="faq__question">Een koffer?</h2><div class="faq__answer"><p>Liever een <strong>backpack</strong>.</p></div></article><article class="faq"><h2 class="faq__question">Een tas?</h2><div class="faq__answer"><p>Ja.</p></div></article></body></html>',
            "{$b}/reis-categorie/noorwegen/" => '<html><body class="term-479"><div class="page-header__image" style="background-image: url('.$b.'/app/uploads/2018/11/land.jpg)"></div><h1 class="page-header__title">Noorwegen</h1><div class="page-introduction"><p>Fjorden</p></div></body></html>',
            "{$b}/reis-categorie/hostel/" => '<html><body class="term-480"><h1 class="page-header__title">Hostel</h1></body></html>',
            "{$b}/reis-categorie/bestemming/" => '<html><body class="term-481"><h1 class="page-header__title">Bestemming</h1></body></html>',
            "{$b}/category/reisverslagen/" => '<html><body class="category-127"><h1 class="page-header__title">Reisverslagen</h1><div class="page-introduction"><p>Verhalen</p></div></body></html>',
            "{$b}/tag/citytrip/" => '<html><body class="tag-23"><h1 class="page-header__title">Citytrip</h1><div class="archive--post"><a class="post-teaser" href="'.$b.'/winter-fotochallenge/"></a></div></body></html>',
        ];
    }

    /** The homepage: a photo slide, a video slide, section titles, one inspiration slide and the "over Avanta" block. */
    private static function home(): string
    {
        $b = self::BASE;

        return '<html><body class="home"><div class="homepage__slides">'
            .'<div class="slide"><div class="slide__image" style="background-image: url('.$b.'/app/uploads/2026/08/slide.jpg); "></div><div class="slide__pretitle">chase the snow!</div><div class="slide__title">winters avontuur</div><a class="slide__btn" href="'.$b.'/reis/?trip_destination=479&amp;trip_new=1">alle winterreizen</a></div>'
            .'<div class="slide"><div class="slide__video"><iframe src="https://www.youtube.com/embed/Cs45NTbOzqg?x=1"></iframe></div><div class="slide__pretitle">geen uithoek te ver</div><div class="slide__title">All over the world</div><a class="slide__btn" href="'.$b.'/blog/">laat je inspireren</a></div>'
            .'</div>'
            .'<section class="homepage__last-minutes"><h2 class="section__title">Inpakken en wegwezen!</h2><div class="section__subtitle">voor reiskriebels</div><div class="section__footer"><a class="btn">Meer last-minutes</a></div></section>'
            .'<section class="homepage__trip-types"><h2 class="section__title">Met Avanta reis je zoals reizen bedoeld is</h2><div class="section__subtitle">voor verschillende leeftijden</div></section>'
            .'<section class="homepage__inspiration"><div class="slide"><div class="slide__figure" style="background-image: url('.$b.'/app/uploads/2026/08/inspiratie.jpg)"></div><div class="slide__title">De Avanta way of life</div><div class="slide__text">Natuur en cultuur.</div></div></section>'
            .'<section class="homepage__popular"><h2 class="section__title">Onze bestemmingen</h2><div class="section__subtitle">naar alle hoeken</div></section>'
            .'<section class="homepage__blog"><h2 class="section__title">Blog</h2><div class="section__subtitle">Tips en verhalen</div><div class="section__footer"><a class="btn">Meer blogberichten</a></div></section>'
            .'<section class="homepage__about"><h2 class="section__title">Voor Avanta Reizen is geen bestemming te ver</h2><div class="section__content">Sinds 1986 op reis. <a class="readon" href="'.$b.'/over-ons/">Lees meer</a></div><div class="about__image"><img src="'.$b.'/app/uploads/2018/10/over.jpg"></div></section>'
            .'</body></html>';
    }

    private static function archive(string $title, string $introduction, string $extra = ''): string
    {
        return '<html><body><div class="page-header"><h1 class="page-header__title">'.$title.'</h1></div><div class="page-introduction"><p>'.$introduction.'</p></div>'.$extra.'</body></html>';
    }

    public static function trip(int $id, string $title, string $departure, ?string $guideSlug, string $price = '1.249'): string
    {
        $b = self::BASE;

        return '<html><body class="postid-'.$id.'"><div class="page-header"><div class="page-header__image" style="background-image: url('.$b.'/app/uploads/2018/09/hero.jpg);"></div><h1 class="page-header__title">'.$title.'</h1></div>
            <div class="page-introduction"><p>Fjorden en bergen</p></div>
            <div class="page-content"><div class="page-content__text"><p>Een mooie reis. <a href="'.$b.'/blog/">Blog</a></p><p><img src="'.$b.'/app/uploads/2018/09/binnen.jpg" alt="binnen"></p></div></div>
            <div class="trip__meta"><span class="trip__price">&euro;'.$price.',-</span><span class="trip__additional-costs">Bijkomende kosten <span>&euro;300,-</span></span>
            <dl><dt>Reiscode</dt><dd>20-NOR-1</dd><dt>Vertrek</dt><dd>'.$departure.'</dd><dt>Reisduur</dt><dd>8 dagen</dd>
            <dt>Bestemming</dt><dd><a href="'.$b.'/reis-categorie/noorwegen/">Noorwegen</a></dd>'.($guideSlug === null ? '' : '<dt>Reisleider</dt><dd><a href="'.$b.'/reisleider/'.$guideSlug.'/">Jan</a></dd>').'</dl></div>
            <div class="trip-types"><a class="trip-type" href="'.$b.'/reis-categorie/hostel/" title="Hostel"></a></div>
            <div class="trip__guaranteed"><h3>Gegarandeerd vertrek</h3></div>
            <div class="page-gallery"><div class="section__title">Sfeer</div><img src="'.$b.'/app/uploads/2018/09/een.jpg" alt="een"></div></body></html>';
    }
}
