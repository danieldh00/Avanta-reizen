<?php

namespace Tests\Feature\Blog;

use App\Domains\Audit\AuditEntry;
use App\Domains\Audit\AuditLabels;
use App\Domains\Blog\Post;
use App\Domains\Blog\PostRevision;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Pages\Page;
use App\Domains\Redirects\Redirect;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\ApiContract;
use Tests\TestCase;

/**
 * Blog posts over the API: rights, create with a free address, concept with version check, publish and schedule,
 * restore, address with a 301, categories and tags, featured, online/offline, delete.
 */
class PostsApiTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private const URL = '/api/blog';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function editor(): User
    {
        return User::factory()->role(Role::Editor)->create();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return TestResponse<JsonResponse>
     */
    private function create(User $user, array $input): TestResponse
    {
        return $this->actingAs($user)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, $input);
    }

    private function createId(User $user, string $slug): string
    {
        $id = $this->create($user, ['title' => 'Bericht '.$slug, 'slug' => $slug])->assertCreated()->json('id');
        $this->assertIsString($id);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private static function draft(int $version, array $state = []): array
    {
        return $state + ['draft_version' => $version, 'title' => 'Terug van Noorwegen', 'intro' => '', 'excerpt' => '',
            'image_media_id' => null, 'seo_title' => '', 'seo_description' => '', 'post_date' => null, 'blocks' => []];
    }

    private static function term(string $kind, string $slug): string
    {
        $id = (string) Str::uuid();
        DB::table('post_terms')->insert(['id' => $id, 'kind' => $kind, 'slug' => $slug, 'name' => ucfirst($slug),
            'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_the_screen_needs_a_session_and_the_right_content(): void
    {
        $post = Post::query()->create(['slug' => 'oud-bericht', 'title' => 'Oud']);
        $url = self::URL.'/'.$post->id;
        $this->withHeaders(self::SPA_ORIGIN)->getJson(self::URL)->assertUnauthorized();

        $as = $this->actingAs(User::factory()->role(Role::Accounting)->create())->withHeaders(self::SPA_ORIGIN);
        $as->getJson(self::URL)->assertForbidden();
        $as->getJson($url)->assertForbidden();
        $as->postJson(self::URL, ['title' => 'X', 'slug' => 'x'])->assertForbidden();
        $as->putJson($url.'/concept', self::draft(0))->assertForbidden();
        $as->postJson($url.'/publiceren', ['draft_version' => 0])->assertForbidden();
        $as->patchJson($url.'/adres', ['slug' => 'nieuw'])->assertForbidden();
        $as->postJson($url.'/voorbeeld')->assertForbidden();
        $as->patchJson($url.'/kenmerken', ['featured' => true])->assertForbidden();
        $as->patchJson($url.'/online', ['online' => true])->assertForbidden();
        $as->deleteJson($url)->assertForbidden();
        $this->assertDatabaseHas('posts', ['id' => $post->id, 'slug' => 'oud-bericht']);

        $editor = $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN);
        $editor->getJson(self::URL.'/'.Str::uuid())->assertNotFound();
        $editor->postJson($url.'/versies/'.Str::uuid().'/terugzetten', ['draft_version' => 0])->assertNotFound();
        // Not a uuid: the route of the categories and tags stays free.
        $editor->getJson(self::URL.'/geen-id')->assertNotFound();
    }

    public function test_a_post_gets_a_free_address_next_to_pages_and_the_site(): void
    {
        $editor = $this->editor();
        $this->create($editor, ['title' => 'Terug', 'slug' => 'terug-van-noorwegen'])->assertCreated()
            ->assertJsonPath('slug', 'terug-van-noorwegen')->assertJsonPath('published', false)->assertJsonPath('has_draft', true)
            ->assertJsonPath('can_go_online', false)->assertJsonPath('term_ids', []);
        Page::query()->create(['path' => '/over-ons/', 'title' => 'Over ons']);

        $this->create($editor, ['title' => 'X', 'slug' => 'terug-van-noorwegen'])->assertUnprocessable()->assertJsonPath('errors.slug.0', 'Dit adres is al in gebruik.');
        $this->create($editor, ['title' => 'X', 'slug' => 'over-ons'])->assertUnprocessable()->assertJsonPath('errors.slug.0', 'Op dit adres staat een pagina. Kies een ander.');
        $this->create($editor, ['title' => 'X', 'slug' => 'reis'])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->create($editor, ['title' => 'X', 'slug' => 'Met Spatie'])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->create($editor, ['title' => '', 'slug' => 'leeg'])->assertUnprocessable()->assertJsonValidationErrors('title');

        // A page cannot take the address of a post either.
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson('/api/paginas', ['title' => 'X', 'slug' => 'terug-van-noorwegen'])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->assertSame(1, AuditEntry::query()->where('action', 'post.created')->count());
        $this->assertSame('Blogbericht aangemaakt', app(AuditLabels::class)->action('post.created'));
    }

    public function test_the_concept_is_checked_and_guarded_by_its_version(): void
    {
        $editor = $this->editor();
        $id = $this->createId($editor, 'noorwegen');
        $url = self::URL.'/'.$id.'/concept';
        $as = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN);

        $as->putJson($url, self::draft(0, ['title' => ' Terug ', 'excerpt' => "Kort\r\nverslag", 'post_date' => '2027-03-01T09:30',
            'blocks' => [['type' => 'tekst', 'data' => ['html' => '<p>Mooi<script>x</script></p>']]]]))->assertOk()
            ->assertJsonPath('draft_version', 1)->assertJsonPath('state.title', 'Terug')->assertJsonPath('state.excerpt', "Kort\nverslag")
            ->assertJsonPath('state.post_date', '2027-03-01T09:30:00+01:00')->assertJsonPath('state.blocks.0.data.html', '<p>Mooi</p>');

        $as->putJson($url, self::draft(0))->assertStatus(409);
        $as->putJson($url, self::draft(1, ['post_date' => '1-3-2027']))->assertUnprocessable()->assertJsonPath('errors.post_date.0', 'Vul een geldige datum en tijd in.');
        $as->putJson($url, self::draft(1, ['blocks' => [['type' => 'home-zoekbalk']]]))->assertUnprocessable()->assertJsonValidationErrors('blocks.0.type');
        $as->putJson($url, self::draft(1, ['title' => "Tab\tin titel"]))->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->assertSame(1, Post::query()->findOrFail($id)->draft_version);
    }

    public function test_publishing_with_a_future_date_schedules_and_a_version_comes_back(): void
    {
        Carbon::setTestNow('2027-01-10 12:00:00');
        $editor = $this->editor();
        $id = $this->createId($editor, 'noorwegen');
        $as = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN);
        $as->putJson(self::URL.'/'.$id.'/concept', self::draft(0, ['post_date' => '2027-03-01T09:30',
            'blocks' => [['type' => 'citaat', 'data' => ['tekst' => 'Eerste']]]]))->assertOk();

        $as->postJson(self::URL.'/'.$id.'/publiceren', ['draft_version' => 0])->assertStatus(409);
        $as->postJson(self::URL.'/'.$id.'/publiceren', ['draft_version' => 1, 'note' => 'Eerste'])->assertOk()
            ->assertJsonPath('published', true)->assertJsonPath('scheduled', true)->assertJsonPath('has_draft', false)
            ->assertJsonPath('revisions.0.version', 1)->assertJsonPath('revisions.0.published_by', $editor->name);
        $as->getJson(self::URL.'?status=ingepland')->assertOk()->assertJsonCount(1, 'items');
        $as->getJson(self::URL.'?status=online')->assertOk()->assertJsonCount(0, 'items');

        // Emptying the date of a scheduled post publishes it now; after that the moment of that publication stays.
        $as->putJson(self::URL.'/'.$id.'/concept', self::draft(2, ['title' => 'Nieuw']))->assertOk();
        $as->getJson(self::URL.'?status=concept')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.title', 'Nieuw');
        $as->postJson(self::URL.'/'.$id.'/publiceren', ['draft_version' => 3])->assertOk()->assertJsonPath('title', 'Nieuw')
            ->assertJsonPath('scheduled', false)->assertJsonPath('post_date', '2027-01-10T12:00:00+00:00');
        Carbon::setTestNow('2027-01-12 12:00:00');
        $as->putJson(self::URL.'/'.$id.'/concept', self::draft(4, ['title' => 'Nieuw']))->assertOk();
        $as->postJson(self::URL.'/'.$id.'/publiceren', ['draft_version' => 5])->assertOk()->assertJsonPath('post_date', '2027-01-10T12:00:00+00:00');

        $first = PostRevision::query()->where('post_id', $id)->where('version', 1)->firstOrFail()->id;
        $as->postJson(self::URL.'/'.$id.'/versies/'.$first.'/terugzetten', ['draft_version' => 6])->assertOk()
            ->assertJsonPath('has_draft', true)->assertJsonPath('state.title', 'Terug van Noorwegen')
            ->assertJsonPath('state.blocks.0.data.tekst', 'Eerste');
        $as->deleteJson(self::URL.'/'.$id.'/concept', ['draft_version' => 7])->assertOk()->assertJsonPath('state.title', 'Nieuw');
        $this->assertSame(['post.draft_saved', 'post.published', 'post.draft_saved', 'post.published', 'post.draft_saved', 'post.published', 'post.revision_restored', 'post.draft_discarded'],
            AuditEntry::query()->where('action', 'like', 'post.%')->where('action', '<>', 'post.created')->orderBy('occurred_at')->pluck('action')->all());
    }

    public function test_the_first_publication_keeps_the_imported_post_as_version_0(): void
    {
        $post = Post::query()->create(['slug' => 'oud', 'title' => 'Oud']);
        $post->body_html = '<p>Uit de import</p>';
        $post->published = true;
        $post->published_at = Carbon::parse('2020-05-01 10:00:00');
        $post->save();
        $as = $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN);
        $url = self::URL.'/'.$post->id;
        $as->putJson($url.'/concept', self::draft(0))->assertOk();
        $as->postJson($url.'/publiceren', ['draft_version' => 1])->assertOk()->assertJsonPath('revisions.1.version', 0);
        $imported = PostRevision::query()->where('post_id', $post->id)->where('version', 0)->firstOrFail();
        $as->postJson($url.'/versies/'.$imported->id.'/terugzetten', ['draft_version' => 2])->assertOk()
            ->assertJsonPath('state.title', 'Oud')->assertJsonPath('state.blocks.0.data.html', '<p>Uit de import</p>')
            ->assertJsonPath('state.post_date', '2020-05-01T10:00:00+00:00');
    }

    public function test_a_new_address_leaves_a_301_and_a_chain_stays_short(): void
    {
        $editor = $this->editor();
        $id = $this->createId($editor, 'noorwegen');
        $other = $this->createId($editor, 'zweden');
        $as = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN);

        $as->patchJson(self::URL.'/'.$id.'/adres', ['slug' => 'terug-van-noorwegen'])->assertOk()->assertJsonPath('slug', 'terug-van-noorwegen');
        $as->patchJson(self::URL.'/'.$id.'/adres', ['slug' => 'noorwegen-2027'])->assertOk();
        $as->patchJson(self::URL.'/'.$id.'/adres', ['slug' => 'noorwegen-2027'])->assertOk();
        $this->assertSame(['/noorwegen/' => '/noorwegen-2027/', '/terug-van-noorwegen/' => '/noorwegen-2027/'],
            Redirect::query()->orderByRaw('from_path COLLATE "C"')->pluck('to_url', 'from_path')->all());

        $as->patchJson(self::URL.'/'.$id.'/adres', ['slug' => 'zweden'])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $as->patchJson(self::URL.'/'.$id.'/adres', ['slug' => 'api'])->assertUnprocessable()->assertJsonValidationErrors('slug');

        // Deleting the post sends its address and the redirects that led to it to the blog overview.
        $as->deleteJson(self::URL.'/'.$id)->assertNoContent();
        $this->assertSame(['/noorwegen-2027/' => '/blog/', '/noorwegen/' => '/blog/', '/terug-van-noorwegen/' => '/blog/'],
            Redirect::query()->orderByRaw('from_path COLLATE "C"')->pluck('to_url', 'from_path')->all());

        // A new post on one of those addresses takes it back once it is published (a concept keeps the redirect).
        $new = $this->createId($editor, 'noorwegen');
        $this->assertSame(3, Redirect::query()->count());
        $as->postJson(self::URL.'/'.$new.'/publiceren', ['draft_version' => 0])->assertOk();
        $this->assertSame(['/noorwegen-2027/' => '/blog/', '/terug-van-noorwegen/' => '/blog/'],
            Redirect::query()->orderByRaw('from_path COLLATE "C"')->pluck('to_url', 'from_path')->all());
        $this->assertSame('zweden', Post::query()->findOrFail($other)->slug);
        $this->assertSame(2, AuditEntry::query()->where('action', 'post.moved')->count());
    }

    public function test_categories_tags_and_featured_are_set_and_only_one_post_is_featured(): void
    {
        $editor = $this->editor();
        $first = $this->createId($editor, 'noorwegen');
        $second = $this->createId($editor, 'zweden');
        $category = self::term('categorie', 'reisverslagen');
        $tag = self::term('tag', 'kamperen');
        $as = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN);

        $as->patchJson(self::URL.'/'.$first.'/kenmerken', ['term_ids' => [$category, $tag]])->assertOk()
            ->assertJsonCount(2, 'term_ids')->assertJsonPath('term_choices', [
                ['id' => $category, 'kind' => 'categorie', 'name' => 'Reisverslagen'],
                ['id' => $tag, 'kind' => 'tag', 'name' => 'Kamperen'],
            ]);
        $as->patchJson(self::URL.'/'.$first.'/kenmerken', ['term_ids' => [$tag, $category]])->assertOk();
        $as->patchJson(self::URL.'/'.$first.'/kenmerken', ['term_ids' => [(string) Str::uuid()]])->assertUnprocessable()->assertJsonValidationErrors('term_ids');
        $as->patchJson(self::URL.'/'.$first.'/kenmerken', ['term_ids' => ['geen-id']])->assertUnprocessable();
        $this->assertSame(2, DB::table('post_term_links')->where('post_id', $first)->count());
        $this->assertSame(1, AuditEntry::query()->where('action', 'post.details_changed')->count());

        // Featured only online; choosing another ends the first.
        $as->patchJson(self::URL.'/'.$first.'/kenmerken', ['featured' => true])->assertUnprocessable()->assertJsonValidationErrors('featured');
        foreach ([$first, $second] as $id) {
            $as->postJson(self::URL.'/'.$id.'/publiceren', ['draft_version' => 0])->assertOk();
        }
        $as->patchJson(self::URL.'/'.$first.'/kenmerken', ['featured' => true])->assertOk()->assertJsonPath('featured', true);
        // Featuring takes the shared transaction lock before the row lock, so two editors run one after the other.
        $statements = [];
        DB::listen(function (QueryExecuted $query) use (&$statements): void {
            $statements[] = $query->sql;
        });
        $as->patchJson(self::URL.'/'.$second.'/kenmerken', ['featured' => true])->assertOk()->assertJsonPath('featured', true);
        $advisory = array_search('SELECT pg_advisory_xact_lock(hashtext(?))', $statements, true);
        $rowLock = array_key_first(array_filter($statements, fn (string $sql): bool => str_contains($sql, 'from "posts"') && str_contains($sql, 'for update')));
        $this->assertIsInt($advisory);
        $this->assertIsInt($rowLock);
        $this->assertLessThan($rowLock, $advisory);
        $this->assertFalse(Post::query()->findOrFail($first)->featured);

        // Offline ends featured; deleting a term removes its links.
        $as->patchJson(self::URL.'/'.$second.'/online', ['online' => false])->assertOk()->assertJsonPath('featured', false)->assertJsonPath('published', false);
        DB::table('post_terms')->where('id', $tag)->delete();
        $as->getJson(self::URL.'/'.$first)->assertOk()->assertJsonPath('term_ids', [$category]);
    }

    public function test_online_only_after_a_publication_and_delete_removes_links(): void
    {
        $editor = $this->editor();
        $id = $this->createId($editor, 'noorwegen');
        $as = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN);
        $as->patchJson(self::URL.'/'.$id.'/online', ['online' => true])->assertUnprocessable()->assertJsonValidationErrors('published');

        $imported = Post::query()->create(['slug' => 'oud', 'title' => 'Oud']);
        $imported->body_html = '<p>Uit de import</p>';
        $imported->save();
        $as->getJson(self::URL.'/'.$imported->id)->assertOk()->assertJsonPath('state.blocks.0.data.html', '<p>Uit de import</p>');
        $as->patchJson(self::URL.'/'.$imported->id.'/online', ['online' => true])->assertOk()->assertJsonPath('published', true);
        $as->getJson(self::URL.'?status=offline')->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.slug', 'noorwegen');
        ApiContract::assertMatches($as->getJson(self::URL.'?zoek=oud')->assertOk()->assertJsonCount(1, 'items'), 'posts.index');

        $as->patchJson(self::URL.'/'.$id.'/kenmerken', ['term_ids' => [self::term('tag', 'kamperen')]])->assertOk();
        $as->deleteJson(self::URL.'/'.$id)->assertNoContent();
        $this->assertSame(0, DB::table('post_term_links')->count());
        $this->assertSame(['oud'], Post::query()->pluck('slug')->all());
        $this->assertSame(1, AuditEntry::query()->where('action', 'post.deleted')->count());
    }
}
