<?php

namespace Tests\Feature\Import;

use App\Domains\Blog\Post;
use App\Domains\Cms\Faq;
use App\Domains\Cms\FaqCategory;
use App\Domains\Cms\ListHeader;
use App\Domains\Cms\PostTerm;
use App\Domains\Guides\Guide;
use App\Domains\Media\Media;
use App\Domains\Pages\Page;
use App\Domains\Redirects\Redirect;
use App\Domains\Trips\Trip;
use App\Domains\Trips\TripCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use Tests\Support\FakeWordPressSite;
use Tests\TestCase;

/**
 * `avanta:import-wordpress` against a made-up site: dry run writes nothing, the real run imports in order, running it
 * again changes nothing, and what was changed in the CRM stays.
 */
class ImportWordPressCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $cache;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Media::DISK);
        Storage::fake(Media::INCOMING_DISK);
        $this->cache = sys_get_temp_dir().'/wp-import-test-'.bin2hex(random_bytes(4));
        FakeWordPressSite::fake();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->cache);
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function import(array $options = []): PendingCommand
    {
        $command = $this->artisan('avanta:import-wordpress', ['--site' => FakeWordPressSite::BASE, '--cache' => $this->cache, '--delay' => 0, ...$options]);
        assert($command instanceof PendingCommand);

        return $command;
    }

    public function test_a_dry_run_counts_and_writes_nothing(): void
    {
        $guides = Guide::query()->count();
        $countries = TripCategory::query()->count();

        $this->import(['--dry-run' => true])->assertSuccessful()->expectsOutputToContain('Droogloop');

        $this->assertSame($guides, Guide::query()->count());
        $this->assertSame(0, Trip::query()->count());
        $this->assertSame($countries, TripCategory::query()->count());
        $this->assertSame(0, Media::query()->count());
        $this->assertSame(0, Faq::query()->count());
    }

    public function test_the_import_fills_the_tables_and_links_them(): void
    {
        $this->import()->assertSuccessful();

        $guide = Guide::query()->where('slug', 'jan-proef')->firstOrFail();
        $this->assertSame(269, $guide->legacy_post);
        $this->assertSame('Proef', $guide->surname);
        $this->assertSame('2012', $guide->since);
        $this->assertSame('Mooi', $guide->quote);
        $this->assertTrue($guide->published);
        $this->assertNotNull($guide->portrait_media_id);
        $this->assertSame(2, DB::table('guide_media')->where('guide_id', $guide->id)->count());
        $this->assertStringContainsString('href="/reis/8-dagen-noorwegen/"', $guide->body_html);
        $this->assertStringNotContainsString('script', $guide->body_html);

        $trip = Trip::query()->where('legacy_post', 1001)->firstOrFail();
        $this->assertSame('8-dagen-noorwegen', $trip->slug);
        $this->assertSame(124900, $trip->price_cents);
        $this->assertSame(30000, $trip->extra_costs_cents);
        $this->assertSame('2030-02-15', $trip->departure_date->toDateString());
        $this->assertSame(8, $trip->duration_days);
        $this->assertTrue($trip->guaranteed);
        $this->assertTrue($trip->published);
        $this->assertSame($guide->id, $trip->guide_id);
        $this->assertNotNull($trip->hero_media_id);
        $this->assertMatchesRegularExpression('~<img src="/[^"]+\.webp" alt="binnen"~', $trip->body_html);
        $this->assertStringContainsString('href="/blog/"', $trip->body_html);
        $this->assertSame(1, DB::table('trip_gallery')->where('trip_id', $trip->id)->count());
        $this->assertEqualsCanonicalizing(['noorwegen', 'hostel'], TripCategory::query()
            ->whereIn('id', DB::table('trip_category_links')->where('trip_id', $trip->id)->pluck('category_id'))->pluck('slug')->all());

        // The seeded country is reused, not doubled; its old id is now known.
        $this->assertSame(1, TripCategory::query()->where('slug', 'noorwegen')->count());
        $this->assertSame(479, TripCategory::query()->where('slug', 'noorwegen')->firstOrFail()->getAttribute('legacy_term'));
        $this->assertSame('hostel', TripCategory::query()->where('slug', 'hostel')->firstOrFail()->kind->value === 'type' ? 'hostel' : '');
        $this->assertFalse(TripCategory::query()->where('slug', 'bestemming')->exists(), 'a placeholder category is skipped');

        $this->assertSame(2, Faq::query()->count());
        $this->assertSame('Bagage', FaqCategory::query()->firstOrFail()->name);
        $this->assertStringContainsString('<strong>backpack</strong>', Faq::query()->where('slug', 'bagage-1')->firstOrFail()->answer_html);
        $this->assertSame('reisverslagen', PostTerm::query()->where('kind', 'categorie')->firstOrFail()->slug);
        $this->assertSame(23, PostTerm::query()->where('kind', 'tag')->firstOrFail()->legacy_term);
    }

    public function test_pages_and_posts_are_imported_with_their_links_gallery_and_redirects(): void
    {
        $this->import()->assertSuccessful();

        $page = Page::query()->where('path', '/over-ons/')->firstOrFail();
        $this->assertSame(77, $page->legacy_page);
        $this->assertSame('Wie', $page->pretitle);
        $this->assertTrue($page->published);
        $this->assertFalse($page->managed_in_crm);
        $this->assertStringContainsString('href="/over-ons/team/"', $page->body_html);
        $this->assertSame(['tekst', 'galerij'], array_column($page->blocks, 'type'));
        $this->assertTrue(Page::query()->where('path', '/over-ons/team/')->exists());
        $this->assertSame([], Page::query()->where('path', '/over-ons/team/')->firstOrFail()->blocks);
        $this->assertSame(1, Page::query()->where('path', '/')->count(), 'the homepage comes from its own import, not from the page sitemap');
        $this->assertFalse(Page::query()->where('path', '/blog/')->exists());

        $post = Post::query()->where('slug', 'winter-fotochallenge')->firstOrFail();
        $this->assertSame(500, $post->legacy_post);
        $this->assertSame('2026-04-21 12:52:24', $post->published_at?->utc()->format('Y-m-d H:i:s'));
        $this->assertTrue($post->featured);
        $this->assertTrue($post->published);
        $this->assertNotNull($post->image_media_id);
        $this->assertEqualsCanonicalizing(['reisverslagen', 'citytrip'], PostTerm::query()
            ->whereIn('id', DB::table('post_term_links')->where('post_id', $post->id)->pluck('post_term_id'))->pluck('slug')->all());
        $this->assertFalse(Post::query()->where('legacy_post', 501)->exists(), 'a post without title is skipped');

        // The old address with a character the new slug cannot hold leads to the new address.
        $this->assertSame('/reis/8-dagen-noorwegen-2/', Redirect::query()->where('from_path', '/reis/±8-dagen-noorwegen/')->value('to_url'));
    }

    public function test_a_page_published_in_the_crm_is_not_overwritten(): void
    {
        $this->import()->assertSuccessful();
        Page::query()->where('path', '/over-ons/')->update(['managed_in_crm' => true, 'title' => 'Nieuwe titel']);
        Post::query()->where('slug', 'winter-fotochallenge')->update(['draft' => ['title' => 'Concept']]);

        $this->import(['--update' => true])->assertSuccessful();

        $this->assertSame('Nieuwe titel', Page::query()->where('path', '/over-ons/')->firstOrFail()->title);
        $this->assertSame('Winter fotochallenge', Post::query()->where('slug', 'winter-fotochallenge')->firstOrFail()->title);
    }

    public function test_a_trip_without_a_departure_date_is_skipped_and_a_double_slug_gets_a_suffix(): void
    {
        $this->import()->assertSuccessful()->expectsOutputToContain('waarschuwing');

        $this->assertFalse(Trip::query()->where('legacy_post', 1003)->exists());
        $this->assertSame('8-dagen-noorwegen-2', Trip::query()->where('legacy_post', 1002)->firstOrFail()->slug);
    }

    public function test_running_again_changes_nothing_and_keeps_changes_made_in_the_crm(): void
    {
        $this->import()->assertSuccessful();
        $counts = [Guide::query()->count(), Trip::query()->count(), Media::query()->count(), Faq::query()->count(), PostTerm::query()->count(), TripCategory::query()->count()];
        Trip::query()->where('legacy_post', 1001)->update(['title' => 'Aangepast in het CRM']);
        Faq::query()->where('slug', 'bagage-1')->update(['managed_in_crm' => true, 'question' => 'Eigen vraag']);

        $this->import()->assertSuccessful();

        $this->assertSame($counts, [Guide::query()->count(), Trip::query()->count(), Media::query()->count(), Faq::query()->count(), PostTerm::query()->count(), TripCategory::query()->count()]);
        $this->assertSame('Aangepast in het CRM', Trip::query()->where('legacy_post', 1001)->firstOrFail()->title);
        $this->assertSame('Eigen vraag', Faq::query()->where('slug', 'bagage-1')->firstOrFail()->question);

        $this->import(['--update' => true])->assertSuccessful();
        $this->assertSame('8 dagen Noorwegen', Trip::query()->where('legacy_post', 1001)->firstOrFail()->title);
        $this->assertSame($counts[1], Trip::query()->count());
    }

    public function test_without_photos_no_photo_is_downloaded(): void
    {
        $this->import(['--without-photos' => true])->assertSuccessful();

        $this->assertSame(0, Media::query()->count());
        $trip = Trip::query()->where('legacy_post', 1001)->firstOrFail();
        $this->assertNull($trip->hero_media_id);
        $this->assertStringNotContainsString('<img', $trip->body_html);
    }

    public function test_a_list_header_keeps_its_texts_and_only_gets_a_photo_unless_update_is_given(): void
    {
        $before = ListHeader::query()->find('blog')?->title;
        $this->import()->assertSuccessful();
        $this->assertSame($before, ListHeader::query()->findOrFail('blog')->title);

        $this->import(['--update' => true])->assertSuccessful();
        $this->assertSame('Blog', ListHeader::query()->findOrFail('blog')->title);
    }

    public function test_an_address_outside_the_site_is_refused(): void
    {
        $this->import(['--site' => 'http://www.example-reizen.test'])->assertFailed()->expectsOutputToContain('https://');
    }

    public function test_a_second_real_run_at_the_same_time_is_refused(): void
    {
        $lock = Cache::lock('wordpress-import', 60);
        $this->assertTrue($lock->get());

        $this->import()->expectsOutputToContain('Er loopt al een import')->assertFailed();

        $lock->release();
        $this->import(['--dry-run' => true])->assertSuccessful();
    }

    public function test_a_real_run_releases_the_lock_when_it_is_done(): void
    {
        $this->import(['--without-photos' => true])->assertSuccessful();

        $lock = Cache::lock('wordpress-import', 60);
        $this->assertTrue($lock->get());
        $lock->release();
    }

    public function test_a_failing_run_releases_the_lock(): void
    {
        Http::fake(['*' => fn () => throw new \LogicException('boom')]);

        $thrown = null;
        $output = '';
        try {
            $this->withoutMockingConsoleOutput();
            Artisan::call('avanta:import-wordpress', ['--site' => FakeWordPressSite::BASE, '--cache' => $this->cache, '--delay' => 0, '--without-photos' => true]);
        } catch (\Throwable $error) {
            $thrown = $error;
        } finally {
            $output = Artisan::output();
        }

        // The run started (so it held the lock) and then failed on the unreachable site.
        $this->assertStringContainsString('Import gestart.', $output);
        $this->assertNotNull($thrown);
        $lock = Cache::lock('wordpress-import', 60);
        $this->assertTrue($lock->get());
        $lock->release();
    }

    public function test_the_homepage_becomes_homepage_blocks(): void
    {
        $this->import()->assertSuccessful();

        $home = Page::query()->where('path', '/')->firstOrFail();
        $this->assertTrue($home->published);
        $types = array_column($home->blocks, 'type');
        $this->assertSame(['home-slider', 'home-zoekbalk', 'home-lastminutes', 'home-reistypes', 'home-inspiratie', 'home-bestemmingen', 'home-blog', 'home-over'], $types);
        /** @var array{dias: list<array<string, string>>, fotos: list<string>} $slider */
        $slider = $home->blocks[0]['data'];
        $this->assertSame('chase the snow!', $slider['dias'][0]['bovenkop']);
        $this->assertSame('Cs45NTbOzqg', $slider['dias'][1]['youtube']);
        // The video slide has no photo of its own and gets the still image of its video (the best size is missing in
        // this made-up site, the next one is used), so photos and slides stay aligned.
        $this->assertCount(2, $slider['fotos']);
        $this->assertNotSame($slider['fotos'][0], $slider['fotos'][1]);
        $this->assertSame(1, Media::query()->where('legacy_url', 'https://i.ytimg.com/vi/Cs45NTbOzqg/hqdefault.jpg')->count());
        // The old filter link got the slug of the destination instead of the old term id.
        $this->assertSame('/reis/?bestemming=noorwegen&nieuw=1', $slider['dias'][0]['link']);
        /** @var array<string, string> $about */
        $about = $home->blocks[7]['data'];
        $this->assertSame('Sinds 1986 op reis.', $about['tekst']);
        $this->assertSame('Lees meer', $about['linktekst']);
        $this->assertSame('/over-ons/', $about['link']);
    }

    public function test_a_homepage_with_blocks_is_not_overwritten_without_update(): void
    {
        $existing = new Page(['path' => '/', 'title' => 'Homepage']);
        $existing->forceFill(['blocks' => [['id' => 'x', 'type' => 'home-zoekbalk', 'data' => [], 'style' => []]], 'published' => true])->save();

        $this->import()->assertSuccessful();

        $this->assertCount(1, Page::query()->where('path', '/')->firstOrFail()->blocks);

        $this->import(['--update' => true])->assertSuccessful();

        $this->assertCount(8, Page::query()->where('path', '/')->firstOrFail()->blocks);
    }
}
