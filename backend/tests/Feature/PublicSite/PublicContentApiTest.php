<?php

namespace Tests\Feature\PublicSite;

use App\Domains\Blog\Post;
use App\Domains\Captcha\CaptchaSettings;
use App\Domains\Cms\Faq;
use App\Domains\Cms\FaqCategory;
use App\Domains\Media\Media;
use App\Domains\Media\MediaSource;
use App\Domains\Media\MediaStatus;
use App\Domains\Pages\Page;
use App\Domains\Redirects\Redirect;
use App\Domains\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The public read API of pages, blog, FAQ, menus, list headers, settings, sitemap, search and redirects: open, only
 * published content, scheduled posts stay hidden until their time, 404 for the rest.
 */
class PublicContentApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/public';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-06-30 10:00:00');
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makePage(string $path, string $title, bool $published = true): Page
    {
        $page = new Page(['path' => $path, 'title' => $title]);
        $page->forceFill(['published' => $published, 'managed_in_crm' => true, 'body_html' => '']);
        $page->save();

        return $page;
    }

    private function makePost(string $slug, bool $published = true, ?string $publishedAt = '2027-06-01 08:00:00'): Post
    {
        $post = new Post(['slug' => $slug, 'title' => 'Bericht '.$slug]);
        $post->forceFill(['published' => $published, 'published_at' => $publishedAt, 'excerpt' => 'Kort '.$slug, 'managed_in_crm' => true]);
        $post->save();

        return $post;
    }

    public function test_published_page_is_returned_and_concept_is_not(): void
    {
        $this->makePage('/over-ons/', 'Over ons');
        $this->makePage('/geheim/', 'Geheim', false);

        $this->getJson(self::URL.'/paginas?pad='.urlencode('/over-ons/'))->assertOk()->assertJsonPath('title', 'Over ons')->assertJsonPath('homepage', false);
        $this->getJson(self::URL.'/paginas?pad='.urlencode('/geheim/'))->assertNotFound();
        $this->getJson(self::URL.'/paginas?pad='.urlencode('/bestaat-niet/'))->assertNotFound();
        $this->getJson(self::URL.'/paginas?pad='.urlencode('over-ons'))->assertUnprocessable();
        $this->getJson(self::URL.'/paginas')->assertUnprocessable();
        // An address no page can have is not found, so the site goes on to look for a redirect.
        foreach (['/Over-Ons/', '/over_ons/', '/café/', '/'.str_repeat('a', 310).'/', "/a\0b/", "/caf\xE9/"] as $path) {
            $this->getJson(self::URL.'/paginas?pad='.urlencode($path))->assertNotFound();
        }
    }

    public function test_photos_of_a_page_survive_the_cache(): void
    {
        $media = new Media(['title' => 'Berg', 'alt_text' => 'Een berg']);
        $media->source = MediaSource::Upload;
        $media->status = MediaStatus::Ready;
        $media->variants = [800 => 'ab/berg-800.webp', 400 => 'ab/berg-400.webp'];
        $media->save();
        $page = $this->makePage('/met-foto/', 'Met foto');
        $page->forceFill(['blocks' => [['id' => 'b0123456789a', 'type' => 'afbeelding', 'data' => ['foto' => $media->id, 'bijschrift' => ''], 'style' => []]]]);
        $page->save();

        // The file store serializes like production does (the array store used in tests keeps objects as they are).
        config(['cache.default' => 'file']);
        Cache::flush();
        $url = self::URL.'/paginas?pad='.urlencode('/met-foto/');
        $first = $this->getJson($url)->assertOk()->json('photos');
        $second = $this->getJson($url)->assertOk()->json('photos');
        Cache::flush();
        $this->assertSame($first, $second, 'a cached answer is the same as a fresh one');
        $this->assertIsArray($second);
        $this->assertSame('Een berg', data_get($second, $media->id.'.alt'));
    }

    public function test_homepage_is_served_on_the_root_path(): void
    {
        $this->makePage('/', 'Home');

        $this->getJson(self::URL.'/paginas?pad='.urlencode('/'))->assertOk()->assertJsonPath('homepage', true);
    }

    public function test_blog_lists_only_visible_posts_newest_first(): void
    {
        $this->makePost('oud', true, '2027-05-01 08:00:00');
        $this->makePost('nieuw', true, '2027-06-10 08:00:00');
        $this->makePost('concept', false);
        $this->makePost('gepland', true, '2027-07-15 08:00:00');

        $response = $this->getJson(self::URL.'/blog')->assertOk()->assertJsonPath('total', 2);
        $this->assertSame(['nieuw', 'oud'], array_column((array) $response->json('items'), 'slug'));

        $this->getJson(self::URL.'/blog/bericht/nieuw')->assertOk()->assertJsonPath('slug', 'nieuw');
        $this->getJson(self::URL.'/blog/bericht/concept')->assertNotFound();
        $this->getJson(self::URL.'/blog/bericht/gepland')->assertNotFound();
        $this->getJson(self::URL.'/blog?aantal=500')->assertUnprocessable();
    }

    public function test_imported_post_without_excerpt_gets_the_old_summary(): void
    {
        $post = new Post(['slug' => 'import', 'title' => 'Import']);
        $post->forceFill(['published' => true, 'published_at' => '2027-06-01 08:00:00', 'excerpt' => '', 'managed_in_crm' => false,
            'body_html' => '<p>Kijk &amp; luister [gallery ids="1"] <strong>nu</strong></p><p><a href="https://x.example/v">Bekijk de video</a></p>'.str_repeat('<p>lange tekst </p>', 40)]);
        $post->save();
        $short = new Post(['slug' => 'kort', 'title' => 'Kort']);
        $short->forceFill(['published' => true, 'published_at' => '2027-05-01 08:00:00', 'excerpt' => '', 'managed_in_crm' => false, 'body_html' => '<p>Eén zin.</p>']);
        $short->save();

        $summaries = array_column((array) $this->getJson(self::URL.'/blog')->assertOk()->json('items'), 'summary', 'slug');
        $summary = $summaries['import'] ?? '';
        $this->assertIsString($summary);
        $this->assertStringStartsWith('Kijk & luister nu lange tekst', $summary);
        $this->assertStringEndsWith(' ...', $summary);
        $this->assertLessThanOrEqual(197 + 4, strlen($summary));
        $this->assertStringNotContainsString('Bekijk de video', $summary);
        $this->assertSame('Eén zin. ...', $summaries['kort'] ?? null);
    }

    public function test_a_rewritten_post_without_excerpt_shows_its_own_text_and_not_the_imported_one(): void
    {
        $post = Post::query()->create(['slug' => 'herschreven', 'title' => 'Herschreven']);
        $post->forceFill(['body_html' => '<p>Oude importtekst</p>', 'managed_in_crm' => true, 'published' => true, 'published_at' => now()->subDay()]);
        $post->blocks = [['id' => 'b0123456789ab', 'type' => 'kop', 'data' => ['titel' => 'K']],
            ['id' => 'b0123456789ac', 'type' => 'tekst', 'data' => ['html' => '<p>Nieuwe tekst</p>']]];
        $post->save();
        $empty = Post::query()->create(['slug' => 'leeg', 'title' => 'Leeg']);
        $empty->forceFill(['body_html' => '<p>Oude importtekst</p>', 'intro' => 'Vis & friet', 'managed_in_crm' => true, 'published' => true, 'published_at' => now()->subDay()])->save();

        $summaries = array_column((array) $this->getJson(self::URL.'/blog')->assertOk()->json('items'), 'summary', 'slug');
        $this->assertSame('Nieuwe tekst ...', $summaries['herschreven'] ?? null);
        $this->assertSame('Vis & friet ...', $summaries['leeg'] ?? null);
    }

    public function test_scheduled_post_becomes_visible_when_its_time_has_come(): void
    {
        $this->makePost('later', true, '2027-07-15 08:00:00');
        $this->getJson(self::URL.'/blog/bericht/later')->assertNotFound();

        Carbon::setTestNow('2027-07-16 08:00:00');
        Cache::flush();

        $this->getJson(self::URL.'/blog/bericht/later')->assertOk();
    }

    public function test_selection_keeps_the_given_order_and_skips_hidden_posts(): void
    {
        $this->makePost('een');
        $this->makePost('twee');
        $this->makePost('verborgen', false);

        $items = $this->getJson(self::URL.'/blog/selectie?slugs=twee,verborgen,een,Ongeldig!')->assertOk()->json('items');

        $this->assertSame(['twee', 'een'], array_column((array) $items, 'slug'));
        $this->getJson(self::URL.'/blog/selectie')->assertUnprocessable();
    }

    public function test_unknown_blog_term_is_not_found_and_kind_is_checked(): void
    {
        $this->getJson(self::URL.'/blog/term/categorie/bestaat-niet')->assertNotFound();
        $this->getJson(self::URL.'/blog/term/onzin/bestaat-niet')->assertNotFound();
        $this->getJson(self::URL.'/blog/kenmerken')->assertOk()->assertJsonStructure(['tags', 'featured_slug']);
    }

    public function test_faq_menus_headers_and_site_settings(): void
    {
        $category = new FaqCategory(['name' => 'Boeken', 'sort_order' => 1]);
        $category->save();
        $faq = new Faq(['question' => 'Hoe boek ik?', 'answer_html' => '<p>Zo.</p>', 'category_id' => $category->id, 'sort_order' => 1]);
        $faq->forceFill(['slug' => 'hoe-boek-ik'])->save();

        (new FaqCategory(['name' => 'Leeg', 'sort_order' => 2]))->save();

        $faqResponse = $this->getJson(self::URL.'/faq')->assertOk();
        $faqResponse->assertJsonPath('categories.0.questions.0.question', 'Hoe boek ik?');
        $faqResponse->assertJsonCount(1, 'categories');

        $this->getJson(self::URL.'/menus')->assertOk()->assertJsonStructure(['main', 'footer']);
        $this->getJson(self::URL.'/lijstkoppen')->assertOk();

        $site = $this->getJson(self::URL.'/site')->assertOk();
        $this->assertArrayNotHasKey('captcha_secret', (array) $site->json());
        $this->assertArrayNotHasKey('smtp_password', (array) $site->json());
        $site->assertJsonPath('captcha_site_key', '');
    }

    public function test_the_site_key_of_the_captcha_is_public_once_the_captcha_is_in_use_and_the_secret_never(): void
    {
        $settings = app(SettingsService::class);
        $siteKey = '6L'.str_repeat('a', 38);
        $settings->restore(CaptchaSettings::SITE_KEY, $siteKey, true);
        $settings->restore(CaptchaSettings::SECRET, 'geheim-van-google', true);
        Cache::flush();
        // Not in use yet: the switch is off, so the forms must not load anything of Google.
        $this->getJson(self::URL.'/site')->assertOk()->assertJsonPath('captcha_site_key', '');

        $settings->restore(CaptchaSettings::ENABLED, true, true);
        Cache::flush();
        $response = $this->getJson(self::URL.'/site')->assertOk()->assertJsonPath('captcha_site_key', $siteKey);
        $this->assertStringNotContainsString('geheim-van-google', (string) $response->getContent());
    }

    public function test_sitemap_has_published_content_only(): void
    {
        $this->makePage('/over-ons/', 'Over ons');
        $this->makePage('/concept/', 'Concept', false);
        $this->makePost('zichtbaar');
        $this->makePost('verborgen', false);

        $json = json_encode($this->getJson(self::URL.'/sitemap')->assertOk()->json(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        $this->assertStringContainsString('/over-ons/', $json);
        $this->assertStringContainsString('zichtbaar', $json);
        $this->assertStringNotContainsString('/concept/', $json);
        $this->assertStringNotContainsString('verborgen', $json);
    }

    public function test_search_finds_pages_and_posts_and_escapes_wildcards(): void
    {
        $this->makePage('/kamperen-in-noorwegen/', 'Kamperen in Noorwegen');
        $this->makePost('noorwegen-blog');

        $this->getJson(self::URL.'/zoeken?q=Noorwegen')->assertOk()->assertJsonCount(1, 'pages');
        $this->getJson(self::URL.'/zoeken?q=%25%25')->assertOk()->assertJsonCount(0, 'pages');
        $this->getJson(self::URL.'/zoeken?q=a')->assertUnprocessable();
        $this->getJson(self::URL.'/zoeken')->assertUnprocessable();
    }

    public function test_redirect_lookup_and_hit_counter(): void
    {
        $redirect = new Redirect(['from_path' => '/oud/', 'to_url' => '/nieuw/', 'status' => 301]);
        $redirect->save();

        $this->getJson(self::URL.'/doorverwijzing?pad='.urlencode('/oud/'))->assertOk()->assertJson(['to_url' => '/nieuw/', 'status' => 301]);
        $this->getJson(self::URL.'/doorverwijzing?pad='.urlencode('/onbekend/'))->assertNotFound();
        $this->getJson(self::URL.'/doorverwijzing?pad='.urlencode('oud'))->assertUnprocessable();

        // Without the site token nobody may count.
        $this->postJson(self::URL.'/doorverwijzing/treffer', ['pad' => '/oud/'])->assertForbidden();
        $this->withHeader('X-Avanta-Site-Token', 'verkeerd')->postJson(self::URL.'/doorverwijzing/treffer', ['pad' => '/oud/'])->assertForbidden();
        $this->assertSame(0, Redirect::query()->findOrFail($redirect->id)->hits);

        config(['services.public_site.token' => 'site-token-voor-test']);
        $site = ['X-Avanta-Site-Token' => 'site-token-voor-test'];
        $this->postJson(self::URL.'/doorverwijzing/treffer', ['pad' => '/oud/'], $site)->assertNoContent();
        $this->postJson(self::URL.'/doorverwijzing/treffer', ['pad' => '/oud/'], $site)->assertNoContent();
        $this->postJson(self::URL.'/doorverwijzing/treffer', ['pad' => '/onbekend/'], $site)->assertNoContent();

        $fresh = Redirect::query()->findOrFail($redirect->id);
        $this->assertSame(2, $fresh->hits);
        $this->assertNotNull($fresh->last_hit_at);
    }

    public function test_found_answers_are_cached_but_misses_are_not(): void
    {
        $this->getJson(self::URL.'/paginas?pad='.urlencode('/later/'))->assertNotFound();
        $page = $this->makePage('/later/', 'Later');
        // A miss is never stored, so a new page shows at once.
        $this->getJson(self::URL.'/paginas?pad='.urlencode('/later/'))->assertOk()->assertJsonPath('title', 'Later');

        // A hit is kept for a minute.
        $page->forceFill(['title' => 'Nieuwe titel'])->save();
        $this->getJson(self::URL.'/paginas?pad='.urlencode('/later/'))->assertJsonPath('title', 'Later');
        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->getJson(self::URL.'/paginas?pad='.urlencode('/later/'))->assertJsonPath('title', 'Nieuwe titel');
    }

    public function test_selection_is_capped_and_free_input_adds_no_cache_items(): void
    {
        $slugs = [];
        for ($i = 0; $i < 60; $i++) {
            $slugs[] = $this->makePost('bericht-'.$i)->slug;
        }

        $items = $this->getJson(self::URL.'/blog/selectie?slugs='.implode(',', $slugs))->assertOk()->json('items');
        $this->assertCount(50, (array) $items);

        $spy = Cache::spy();
        $this->getJson(self::URL.'/zoeken?q=willekeurig')->assertOk();
        $this->getJson(self::URL.'/blog?pagina=1&aantal=7')->assertOk();
        $this->getJson(self::URL.'/reizen?voor=2031-01-01')->assertOk();
        $this->getJson(self::URL.'/reizen?limiet=7')->assertOk();
        $this->getJson(self::URL.'/blog/bericht/bestaat-niet')->assertNotFound();
        $this->getJson(self::URL.'/doorverwijzing?pad='.urlencode('/onbekend/'))->assertNotFound();
        $spy->shouldNotHaveReceived('put');
    }
}
