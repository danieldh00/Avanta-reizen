<?php

namespace Tests\Feature\PublicSite;

use App\Domains\Guides\Guide;
use App\Domains\Media\Media;
use App\Domains\Media\MediaSource;
use App\Domains\Media\MediaStatus;
use App\Domains\PublicSite\PublicSiteServiceProvider;
use App\Domains\Redirects\RedirectRegistry;
use App\Domains\Trips\CategoryKind;
use App\Domains\Trips\Trip;
use App\Domains\Trips\TripCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The public read API of the travel offer: open without a session, only published content, upcoming trips by
 * "today" in Amsterdam, filters, photos as public images, 404 for anything offline, limit per address.
 */
class PublicTripsApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/public';

    protected function setUp(): void
    {
        parent::setUp();
        // 23:30 UTC is already the next day in Amsterdam.
        Carbon::setTestNow('2027-06-30 23:30:00');
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function guide(string $name, bool $published = true, ?int $legacy = null): Guide
    {
        $guide = new Guide(['name' => $name, 'slug' => Str::slug($name), 'intro' => 'Over '.$name, 'body_html' => '<p>Tekst</p>']);
        $guide->forceFill(['published' => $published, 'legacy_post' => $legacy, 'portrait_media_id' => $this->photo('Portret')->id]);
        $guide->save();

        return $guide;
    }

    private function photo(string $title, MediaStatus $status = MediaStatus::Ready): Media
    {
        $media = new Media(['title' => $title, 'alt_text' => 'Alt '.$title]);
        $media->source = MediaSource::Upload;
        $media->status = $status;
        $media->variants = [800 => 'ab/'.Str::random(6).'-800.webp', 400 => 'ab/'.Str::random(6).'-400.webp'];
        $media->save();

        return $media;
    }

    private function category(string $name, CategoryKind $kind): TripCategory
    {
        // Countries are seeded by the migration; others are made here.
        $category = TripCategory::query()->firstOrNew(['slug' => Str::slug($name)], ['name' => $name, 'kind' => $kind]);
        $category->intro = 'Over '.$name;
        $category->save();

        return $category;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  list<TripCategory>  $categories
     */
    private function trip(string $title, string $departure, ?Guide $guide, array $values = [], array $categories = []): Trip
    {
        $trip = new Trip(['title' => $title, 'slug' => Str::slug($title), 'departure_date' => $departure, 'summary' => 'Kort']);
        $trip->forceFill(['published' => $guide !== null, 'guide_id' => $guide?->id] + $values);
        $trip->save();
        foreach ($categories as $category) {
            DB::table('trip_category_links')->insert(['trip_id' => $trip->id, 'category_id' => $category->id]);
        }

        return $trip;
    }

    /**
     * @param  TestResponse<JsonResponse>  $response
     * @return list<string>
     */
    private static function slugs(TestResponse $response): array
    {
        $items = $response->json('items');

        return array_values(array_map(fn (mixed $item): string => is_array($item) && is_string($item['slug'] ?? null) ? $item['slug'] : '',
            is_array($items) ? $items : []));
    }

    public function test_upcoming_published_trips_with_filters_and_without_large_texts(): void
    {
        $guide = $this->guide('Martijn');
        $norway = $this->category('Noorwegen', CategoryKind::Destination);
        $camping = $this->category('Kamperen', CategoryKind::Type);
        $card = $this->photo('Fjord');
        $this->trip('Fjorden', '2027-07-10', $guide, ['card_media_id' => $card->id, 'trip_code' => 'NO27', 'price_cents' => 89500, 'body_html' => '<p>Lang</p>'], [$norway, $camping]);
        $this->trip('Vandaag weg', '2027-07-01', $guide, ['is_new' => true]);
        $this->trip('Gisteren weg', '2027-06-30', $guide);
        $this->trip('Vol', '2027-08-01', $guide, ['fully_booked' => true], [$norway]);
        $this->trip('Concept', '2027-08-01', null);

        $response = $this->getJson(self::URL.'/reizen')->assertOk();
        $this->assertSame(['vandaag-weg', 'fjorden', 'vol'], self::slugs($response));
        $response->assertJsonPath('items.1.destinations', ['Noorwegen'])->assertJsonPath('items.1.price_cents', 89500)
            ->assertJsonPath('items.1.departure_date', '2027-07-10')->assertJsonPath('items.1.image.alt', 'Alt Fjord')
            ->assertJsonPath('items.0.image', null)->assertJsonMissingPath('items.1.body_html')->assertJsonMissingPath('items.1.id');
        $this->assertSame([400, 800], array_keys((array) $response->json('items.1.image.variants')));

        $this->assertSame(['fjorden'], self::slugs($this->getJson(self::URL.'/reizen?bestemming=noorwegen&type=kamperen')));
        $this->assertSame(['fjorden'], self::slugs($this->getJson(self::URL.'/reizen?bestemming=noorwegen&beschikbaar=1')));
        $this->assertSame(['fjorden', 'vol'], self::slugs($this->getJson(self::URL.'/reizen?zoek=noorw')));
        $this->assertSame(['fjorden'], self::slugs($this->getJson(self::URL.'/reizen?zoek=no27')));
        $this->assertSame(['fjorden'], self::slugs($this->getJson(self::URL.'/reizen?vertrek=2027-07-10')));
        $this->assertSame(['vandaag-weg', 'fjorden'], self::slugs($this->getJson(self::URL.'/reizen?voor=2027-07-31')));
        $this->assertSame(['vandaag-weg'], self::slugs($this->getJson(self::URL.'/reizen?nieuw_eerst=1&limiet=1')));
        $this->getJson(self::URL.'/reizen?bestemming=<script>')->assertUnprocessable();
        $this->getJson(self::URL.'/reizen?limiet=999')->assertUnprocessable();

        $this->getJson(self::URL.'/reizen/kenmerken')->assertOk()
            ->assertExactJson(['departure_dates' => ['2027-07-01', '2027-07-10', '2027-08-01'], 'new_count' => 1]);
    }

    public function test_one_trip_with_texts_photos_guide_and_categories_and_404_when_offline(): void
    {
        $guide = $this->guide('Martijn', legacy: 77);
        $norway = $this->category('Noorwegen', CategoryKind::Destination);
        $hero = $this->photo('Kop');
        $gallery = [$this->photo('Een'), $this->photo('Bezig', MediaStatus::Processing), $this->photo('Twee')];
        $trip = $this->trip('Fjorden', '2027-07-10', $guide, ['hero_media_id' => $hero->id, 'body_html' => '<p>Dag 1</p>',
            'legacy_post' => 1234, 'deposit_cents' => 10000], [$norway]);
        foreach ($gallery as $position => $photo) {
            DB::table('trip_gallery')->insert(['trip_id' => $trip->id, 'media_id' => $photo->id, 'position' => $position]);
        }
        $this->trip('Concept', '2027-08-01', null);

        $this->getJson(self::URL.'/reizen/fjorden')->assertOk()
            ->assertJsonPath('body_html', '<p>Dag 1</p>')->assertJsonPath('hero.alt', 'Alt Kop')
            ->assertJsonPath('gallery.0.alt', 'Alt Een')->assertJsonPath('gallery.1.alt', 'Alt Twee')->assertJsonCount(2, 'gallery')
            ->assertJsonPath('guide.slug', 'martijn')->assertJsonPath('guide.portrait.alt', 'Alt Portret')
            ->assertJsonPath('categories.0.slug', 'noorwegen')->assertJsonPath('deposit_cents', 10000)
            ->assertJsonPath('id', $trip->id)->assertJsonMissingPath('guide_id');
        $this->getJson(self::URL.'/reizen/concept')->assertNotFound();
        $this->getJson(self::URL.'/reizen/bestaat-niet')->assertNotFound()->assertJsonPath('message', 'Niet gevonden.');
        $this->getJson(self::URL.'/reizen/Hoofdletters')->assertNotFound();

        $this->getJson(self::URL.'/reizen/oud/1234')->assertOk()->assertExactJson(['slug' => 'fjorden']);
        $this->getJson(self::URL.'/reizen/oud/9')->assertNotFound();
    }

    public function test_categories_with_trip_counts_and_guides_with_their_trips(): void
    {
        $guide = $this->guide('Martijn', legacy: 77);
        $this->guide('Offline', published: false);
        $norway = $this->category('Noorwegen', CategoryKind::Destination);
        $this->category('Zweden', CategoryKind::Destination);
        $this->trip('Fjorden', '2027-07-10', $guide, [], [$norway]);
        $this->trip('Oud', '2027-06-01', $guide, [], [$norway]);

        $items = $this->getJson(self::URL.'/reistypes?soort=bestemming')->assertOk()->json('items');
        $counts = array_column(is_array($items) ? $items : [], 'trip_count', 'slug');
        $this->assertSame(1, $counts['noorwegen'] ?? null);
        $this->assertSame(0, $counts['zweden'] ?? null);
        $this->getJson(self::URL.'/reistypes?soort=type')->assertOk()->assertJsonCount(0, 'items');
        $this->getJson(self::URL.'/reistypes?soort=onzin')->assertUnprocessable();
        $this->getJson(self::URL.'/reistypes/noorwegen')->assertOk()->assertJsonPath('intro', 'Over Noorwegen');
        $this->getJson(self::URL.'/reistypes/bestaat-niet')->assertNotFound();

        $this->getJson(self::URL.'/reisleiders')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.slug', 'martijn')->assertJsonMissingPath('items.0.body_html');
        foreach (['martijn', '77'] as $reference) {
            $this->getJson(self::URL.'/reisleiders/'.$reference)->assertOk()->assertJsonPath('body_html', '<p>Tekst</p>')
                ->assertJsonCount(1, 'trips')->assertJsonPath('trips.0.slug', 'fjorden')->assertJsonPath('gallery', []);
        }
        $this->getJson(self::URL.'/reisleiders/offline')->assertNotFound();
    }

    public function test_a_block_with_an_old_category_address_still_finds_its_trips(): void
    {
        $guide = $this->guide('Martijn');
        $camping = $this->category('Kamperen', CategoryKind::Type);
        $this->trip('Fjorden', '2027-07-10', $guide, [], [$camping]);
        $camping->update(['slug' => 'kampeerreizen']);
        app(RedirectRegistry::class)->recordMove('/reis-categorie/kamperen/', '/reis-categorie/kampeerreizen/', 'Ander adres', null);

        $this->assertSame(['fjorden'], self::slugs($this->getJson(self::URL.'/reizen?type=kamperen')));
        $this->assertSame([], self::slugs($this->getJson(self::URL.'/reizen?type=bestaat-niet')));
    }

    public function test_a_date_the_database_does_not_know_is_refused(): void
    {
        foreach (['vertrek', 'voor'] as $filter) {
            $this->getJson(self::URL.'/reizen?'.$filter.'=0000-01-01')->assertUnprocessable();
        }
    }

    public function test_an_unknown_slug_writes_no_cache_item(): void
    {
        $spy = Cache::spy();
        foreach (['/reizen/bestaat-niet', '/reistypes/bestaat-niet', '/reisleiders/bestaat-niet'] as $path) {
            $this->getJson(self::URL.$path)->assertNotFound();
        }

        $spy->shouldNotHaveReceived('put');
    }

    public function test_empty_trip_lists_and_searches_are_not_cached(): void
    {
        $spy = Cache::spy();
        $this->getJson(self::URL.'/reizen?vertrek=2031-01-01')->assertOk()->assertJsonPath('items', []);
        $this->getJson(self::URL.'/reizen?zoek=iets')->assertOk();
        $spy->shouldNotHaveReceived('put');
    }

    public function test_answers_are_cached_for_a_minute_and_the_api_has_a_limit(): void
    {
        $guide = $this->guide('Martijn');
        $this->trip('Fjorden', '2027-07-10', $guide);
        $this->assertSame(['fjorden'], self::slugs($this->getJson(self::URL.'/reizen')));
        $this->trip('Zweden', '2027-07-11', $guide);
        // Still the cached answer: the new trip is not in it yet.
        $this->getJson(self::URL.'/reizen')->assertJsonCount(1, 'items');
        Carbon::setTestNow(now()->addSeconds(61));
        $this->assertSame(['fjorden', 'zweden'], self::slugs($this->getJson(self::URL.'/reizen')));

        for ($attempt = 0; $attempt < PublicSiteServiceProvider::LIMIT_PER_MINUTE; $attempt++) {
            $this->getJson(self::URL.'/reisleiders');
        }
        $this->getJson(self::URL.'/reisleiders')->assertTooManyRequests();

        // With the shared site token every visitor has a limit of their own; without it the header counts for nothing.
        config(['services.public_site.token' => 'site-token']);
        $site = ['X-Avanta-Site-Token' => 'site-token', 'X-Avanta-Visitor-Ip' => '203.0.113.7'];
        $this->getJson(self::URL.'/reisleiders', $site)->assertOk();
        $this->getJson(self::URL.'/reisleiders', ['X-Avanta-Visitor-Ip' => '203.0.113.8'])->assertTooManyRequests();
    }
}
