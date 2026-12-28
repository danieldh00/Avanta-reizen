<?php

namespace Tests\Feature\Redirects;

use App\Domains\Blog\Post;
use App\Domains\Blog\PostEditor;
use App\Domains\Guides\Guide;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Pages\Page;
use App\Domains\Pages\PageEditor;
use App\Domains\Redirects\ContentMoved;
use App\Domains\Redirects\Redirect;
use App\Domains\Redirects\RedirectRegistry;
use App\Domains\Trips\CategoryKind;
use App\Domains\Trips\Trip;
use App\Domains\Trips\TripCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Every new address of a guide, trip or category leaves a 301 from the old one; chains stay one step and a move back
 * removes the redirect that would loop.
 */
class ContentMovesTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    /**
     * @return array<string, string>
     */
    private static function redirects(): array
    {
        $result = [];
        foreach (Redirect::query()->orderByRaw('from_path COLLATE "C"')->get(['from_path', 'to_url']) as $redirect) {
            $result[$redirect->from_path] = $redirect->to_url;
        }

        return $result;
    }

    public function test_a_guide_with_a_new_address_or_deleted_leaves_a_301(): void
    {
        $guide = Guide::query()->create(['name' => 'Martijn', 'slug' => 'martijn']);
        $as = $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN);

        $as->patchJson('/api/reisleiders/'.$guide->id, ['slug' => 'martijn-jansen'])->assertOk();
        $as->patchJson('/api/reisleiders/'.$guide->id, ['city' => 'Zwolle'])->assertOk();
        $this->assertSame(['/reisleider/martijn/' => '/reisleider/martijn-jansen/'], self::redirects());

        $as->deleteJson('/api/reisleiders/'.$guide->id)->assertNoContent();
        $this->assertSame(['/reisleider/martijn-jansen/' => '/reisleider/', '/reisleider/martijn/' => '/reisleider/'], self::redirects());
        $this->assertSame(301, Redirect::query()->value('status'));

        // A new guide on an old address takes it back once it is online; offline the redirect keeps working.
        $again = Guide::query()->create(['name' => 'Martijn', 'slug' => 'martijn']);
        $this->assertCount(2, self::redirects());
        $again->published = true;
        $again->save();
        $this->assertSame(['/reisleider/martijn-jansen/' => '/reisleider/'], self::redirects());
    }

    public function test_a_trip_and_a_category_with_a_new_slug_or_merged_leave_a_301(): void
    {
        Event::fake([ContentMoved::class]);
        $trip = new Trip(['title' => 'Noorwegen', 'slug' => 'noorwegen-2027', 'departure_date' => '2027-07-01']);
        $trip->save();
        $type = TripCategory::query()->create(['name' => 'Kamperen', 'slug' => 'kamperen', 'kind' => CategoryKind::Type]);
        $duplicate = TripCategory::query()->create(['name' => 'Kampeerreis', 'slug' => 'kampeerreis', 'kind' => CategoryKind::Type]);
        $as = $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN);

        $as->patchJson('/api/reizen/'.$trip->id, ['slug' => 'noorwegen-zomer'])->assertOk();
        $as->patchJson('/api/reistypes-en-landen/'.$type->id, ['slug' => 'kampeerreizen'])->assertOk();
        $as->postJson('/api/reistypes-en-landen/'.$duplicate->id.'/samenvoegen', ['target_id' => $type->id])->assertOk();

        $this->assertSame([
            '/reis-categorie/kampeerreis/' => '/reis-categorie/kampeerreizen/',
            '/reis-categorie/kamperen/' => '/reis-categorie/kampeerreizen/',
            '/reis/noorwegen-2027/' => '/reis/noorwegen-zomer/',
        ], self::redirects());
        Event::assertDispatched(ContentMoved::class, fn (ContentMoved $event): bool => $event->toPath === '/reis/noorwegen-zomer/');
        Event::assertDispatchedTimes(ContentMoved::class, 3);

        // New content on an old address: a category is visible at once, a trip only once it is online.
        TripCategory::query()->create(['name' => 'Kamperen', 'slug' => 'kamperen', 'kind' => CategoryKind::Type]);
        $again = new Trip(['title' => 'Noorwegen', 'slug' => 'noorwegen-2027', 'departure_date' => '2027-07-01']);
        $again->save();
        $this->assertSame([
            '/reis-categorie/kampeerreis/' => '/reis-categorie/kampeerreizen/',
            '/reis/noorwegen-2027/' => '/reis/noorwegen-zomer/',
        ], self::redirects());
        $again->guide_id = Guide::query()->create(['name' => 'Martijn', 'slug' => 'martijn'])->id;
        $again->published = true;
        $again->save();
        $this->assertSame(['/reis-categorie/kampeerreis/' => '/reis-categorie/kampeerreizen/'], self::redirects());
    }

    public function test_a_scheduled_post_keeps_the_redirect_of_its_address_until_it_is_visible(): void
    {
        app(RedirectRegistry::class)->recordMove('/zomerkamp/', '/blog/', 'Blogbericht verwijderd', null);
        $scheduled = new Post(['slug' => 'zomerkamp', 'title' => 'Zomerkamp']);
        $scheduled->published = true;
        $scheduled->published_at = now()->addWeek();
        $scheduled->save();
        $this->assertSame(['/zomerkamp/' => '/blog/'], self::redirects());

        $scheduled->published_at = now()->subMinute();
        $scheduled->published = false;
        $scheduled->save();
        $scheduled->published = true;
        $scheduled->save();
        $this->assertSame([], self::redirects());
    }

    public function test_chains_stay_short_and_a_move_back_never_loops(): void
    {
        $registry = app(RedirectRegistry::class);
        $registry->recordMove('/a/', '/b/', 'eerste', null);
        $registry->recordMove('/b/', '/c/', 'tweede', null);
        $this->assertSame(['/a/' => '/c/', '/b/' => '/c/'], self::redirects());

        $registry->recordMove('/c/', '/a/', 'terug', null);
        $this->assertSame(['/b/' => '/a/', '/c/' => '/a/'], self::redirects());

        $registry->recordMove('/a/', '/a/', 'niets', null);
        $this->assertCount(2, self::redirects());

        $this->expectException(InvalidArgumentException::class);
        $registry->recordMove('https://example.com/', '/a/', 'fout', null);
    }

    public function test_content_nobody_can_see_leaves_the_redirects_of_visible_content_alone(): void
    {
        $guide = Guide::query()->create(['name' => 'Martijn', 'slug' => 'martijn']);
        $live = new Trip(['title' => 'Noorwegen', 'slug' => 'noorwegen', 'departure_date' => '2027-07-01', 'guide_id' => $guide->id]);
        $live->published = true;
        $live->save();
        $concept = new Trip(['title' => 'Concept', 'slug' => 'concept', 'departure_date' => '2028-07-01']);
        $concept->save();
        $as = $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN);
        $as->patchJson('/api/reizen/'.$live->id, ['slug' => 'noorwegen-2027'])->assertOk();

        // The concept takes the free address: the old links of the visible trip keep working.
        $as->patchJson('/api/reizen/'.$concept->id, ['slug' => 'noorwegen'])->assertOk();
        $this->assertSame('/reis/noorwegen-2027/', self::redirects()['/reis/noorwegen/']);
        // Back and forth never makes a loop.
        $as->patchJson('/api/reizen/'.$concept->id, ['slug' => 'concept'])->assertOk();
        $this->assertSame(['/reis/noorwegen/' => '/reis/noorwegen-2027/'], self::redirects());
        $as->patchJson('/api/reizen/'.$concept->id, ['slug' => 'noorwegen'])->assertOk();
        $as->deleteJson('/api/reizen/'.$concept->id)->assertNoContent();
        $this->assertSame(['/reis/concept/' => '/reis/', '/reis/noorwegen/' => '/reis/noorwegen-2027/'], self::redirects());
    }

    public function test_a_trip_that_was_online_before_still_leaves_a_redirect(): void
    {
        $trip = new Trip(['title' => 'Noorwegen', 'slug' => 'noorwegen', 'departure_date' => '2027-07-01']);
        $trip->save();
        $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN)
            ->deleteJson('/api/reizen/'.$trip->id)->assertNoContent();
        $this->assertSame(['/reis/noorwegen/' => '/reis/'], self::redirects());
    }

    public function test_hidden_pages_posts_and_guides_follow_the_same_rule(): void
    {
        $registry = app(RedirectRegistry::class);
        foreach (['/oud/' => '/nieuw/', '/reisleider/jan/' => '/reisleider/jan-2/'] as $from => $to) {
            $registry->recordMove($from, $to, 'zichtbaar', null);
        }
        $page = new Page(['path' => '/verborgen/', 'title' => 'Verborgen']);
        $page->save();
        app(PageEditor::class)->move($page, 'oud', null, null);
        $this->assertSame('/nieuw/', self::redirects()['/oud/']);
        app(PageEditor::class)->delete($page->refresh(), null);
        $this->assertSame('/nieuw/', self::redirects()['/oud/']);

        // A page deleted below a concept leaves the redirect on the address of that concept.
        $registry->recordMove('/over/', '/nieuw-over/', 'zichtbaar', null);
        (new Page(['path' => '/over/', 'title' => 'Concept']))->save();
        $child = new Page(['path' => '/over/team/', 'title' => 'Team']);
        $child->save();
        app(PageEditor::class)->delete($child->refresh(), null);
        $this->assertSame('/nieuw-over/', self::redirects()['/over/']);

        $post = new Post(['slug' => 'verborgen-bericht', 'title' => 'Verborgen']);
        $post->save();
        app(PostEditor::class)->changeSlug($post, 'oud', null);
        app(PostEditor::class)->delete($post->refresh(), null);
        $this->assertSame('/nieuw/', self::redirects()['/oud/']);

        $guide = Guide::query()->create(['name' => 'Jan', 'slug' => 'jan-nieuw']);
        $as = $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN);
        $as->patchJson('/api/reisleiders/'.$guide->id, ['slug' => 'jan'])->assertOk();
        $as->deleteJson('/api/reisleiders/'.$guide->id)->assertNoContent();
        $this->assertSame('/reisleider/jan-2/', self::redirects()['/reisleider/jan/']);
    }
}
