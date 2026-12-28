<?php

namespace Tests\Feature\Pages;

use App\Domains\Audit\AuditEntry;
use App\Domains\Audit\AuditLabels;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Media\Media;
use App\Domains\Media\MediaSource;
use App\Domains\Media\MediaStatus;
use App\Domains\Pages\Blocks\BlockCatalog;
use App\Domains\Pages\Page;
use App\Domains\Pages\PagePath;
use App\Domains\Pages\PageRevision;
use App\Domains\Redirects\Redirect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\ApiContract;
use Tests\TestCase;

/**
 * Pagina's over the API: rights, create, concept with version check, publish with versions, restore, discard,
 * address with 301s for the whole tree, online/offline, delete.
 */
class PagesApiTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private const URL = '/api/paginas';

    private function editor(): User
    {
        return User::factory()->role(Role::Editor)->create();
    }

    private function photo(MediaStatus $status = MediaStatus::Ready): Media
    {
        $media = new Media(['title' => 'Kampvuur', 'alt_text' => 'Vuur']);
        $media->source = MediaSource::Upload;
        $media->status = $status;
        $media->variants = [400 => 'ab/'.Str::random(6).'-400.webp'];
        $media->save();

        return $media;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return TestResponse<JsonResponse>
     */
    private function create(User $user, array $input): TestResponse
    {
        return $this->actingAs($user)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, $input);
    }

    /**
     * The id of a page created with create().
     *
     * @param  array<string, mixed>  $input
     */
    private function createId(User $user, array $input): string
    {
        $id = $this->create($user, $input)->assertCreated()->json('id');
        $this->assertIsString($id);

        return $id;
    }

    /**
     * A JSON value of a response that must be a list or object.
     *
     * @param  TestResponse<JsonResponse>  $response
     * @return array<mixed>
     */
    private static function jsonArray(TestResponse $response, string $key): array
    {
        $value = $response->json($key);

        return is_array($value) ? $value : [];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private static function draft(int $version, array $state = []): array
    {
        return $state + ['draft_version' => $version, 'title' => 'Over ons', 'pretitle' => '', 'intro' => '',
            'image_media_id' => null, 'seo_title' => '', 'seo_description' => '', 'blocks' => []];
    }

    /** @var TestResponse<JsonResponse>|null */
    private ?TestResponse $lastResponse = null;

    /**
     * @return array<string, list<string>>
     */
    private function lastErrors(): array
    {
        $errors = $this->lastResponse?->json('errors');
        $result = [];
        foreach (is_array($errors) ? $errors : [] as $key => $messages) {
            $result[(string) $key] = array_values(array_filter(is_array($messages) ? $messages : [], 'is_string'));
        }

        return $result;
    }

    /**
     * @return array<string, string> new address per old path
     */
    private static function redirects(): array
    {
        $result = [];
        foreach (Redirect::query()->orderByRaw('from_path COLLATE "C"')->get(['from_path', 'to_url']) as $redirect) {
            $result[$redirect->from_path] = $redirect->to_url;
        }

        return $result;
    }

    public function test_the_screen_needs_a_session_and_the_right_content(): void
    {
        $page = Page::query()->create(['path' => '/over-ons/', 'title' => 'Over ons']);
        $url = self::URL.'/'.$page->id;
        $this->withHeaders(self::SPA_ORIGIN)->getJson(self::URL)->assertUnauthorized();
        $this->withHeaders(self::SPA_ORIGIN)->getJson('/api/blokken')->assertUnauthorized();

        // Accounting has no "content".
        $as = $this->actingAs(User::factory()->role(Role::Accounting)->create())->withHeaders(self::SPA_ORIGIN);
        $as->getJson(self::URL)->assertForbidden();
        $as->getJson('/api/blokken')->assertForbidden();
        $as->getJson($url)->assertForbidden();
        $as->putJson($url.'/concept', self::draft(0))->assertForbidden();
        $as->postJson($url.'/publiceren', ['draft_version' => 0])->assertForbidden();
        $as->patchJson($url.'/adres', ['slug' => 'x'])->assertForbidden();
        $as->postJson($url.'/voorbeeld')->assertForbidden();
        $as->deleteJson($url)->assertForbidden();
        $this->assertDatabaseHas('pages', ['id' => $page->id, 'published' => false]);

        $editor = $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN);
        $editor->getJson(self::URL.'/'.Str::uuid())->assertNotFound();
        $editor->getJson(self::URL.'/geen-id')->assertNotFound();
        $editor->postJson($url.'/versies/'.Str::uuid().'/terugzetten', ['draft_version' => 0])->assertNotFound();
    }

    public function test_the_block_catalog_lists_types_fields_and_ordered_choices(): void
    {
        $response = $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)->getJson('/api/blokken')->assertOk();
        ApiContract::assertMatches($response, 'blocks.catalog');
        $types = array_column(self::jsonArray($response, 'types'), 'type');
        $index = fn (string $type): int => (int) array_search($type, $types, true);
        $response->assertJsonPath('types.'.$index('tekst').'.fields.0.kind', 'richtext')
            ->assertJsonPath('types.'.$index('home-slider').'.home_only', true)
            ->assertJsonPath('types.'.$index('reistypes').'.style.achtergrond', 'soil')
            ->assertJsonPath('limits.blocks', 60);
        $choices = self::jsonArray($response, 'types.'.$index('reizen').'.fields.2.choices');
        $this->assertSame(['6', '3', '9', '12', '24', '60'], array_column($choices, 'value'));
        $response->assertJsonPath('sources.faq', [])->assertJsonPath('sources.types', []);
        $this->assertContains('nederland', array_column(self::jsonArray($response, 'sources.countries'), 'value'));
    }

    public function test_a_page_is_created_offline_under_a_parent_and_reserved_or_taken_addresses_are_refused(): void
    {
        $editor = $this->editor();
        $parent = $this->create($editor, ['title' => 'Avanta', 'slug' => 'avanta-reizen'])->assertCreated()
            ->assertJsonPath('path', '/avanta-reizen/')->assertJsonPath('published', false)->assertJsonPath('has_draft', true)
            ->assertJsonPath('can_go_online', false)->json('id');
        $this->create($editor, ['title' => 'Voorpret', 'slug' => 'voorpret', 'parent_id' => $parent])->assertCreated()
            ->assertJsonPath('path', '/avanta-reizen/voorpret/')->assertJsonPath('parent_path', '/avanta-reizen/');
        $this->assertSame(2, AuditEntry::query()->where('action', 'page.created')->count());

        $this->create($editor, ['title' => 'X', 'slug' => 'avanta-reizen'])->assertUnprocessable()->assertJsonPath('errors.slug.0', 'Op dit adres staat al een pagina.');
        $this->create($editor, ['title' => 'X', 'slug' => 'reis'])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->create($editor, ['title' => 'X', 'slug' => 'Met Spatie'])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->create($editor, ['title' => 'X', 'slug' => 'x', 'parent_id' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors('parent_id');
        $this->create($editor, ['title' => '', 'slug' => 'leeg'])->assertUnprocessable()->assertJsonValidationErrors('title');

        $this->create($editor, ['title' => 'Home', 'homepage' => true])->assertCreated()->assertJsonPath('path', '/')->assertJsonPath('homepage', true);
        $this->create($editor, ['title' => 'Home', 'homepage' => true])->assertUnprocessable()->assertJsonValidationErrors('homepage');

        $found = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'?zoek=voorpret')->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.title', 'Voorpret');
        ApiContract::assertMatches($found, 'pages.index');
    }

    public function test_the_concept_is_checked_cleaned_and_guarded_by_its_version(): void
    {
        $editor = $this->editor();
        $id = $this->createId($editor, ['title' => 'Over ons', 'slug' => 'over-ons']);
        $url = self::URL.'/'.$id.'/concept';
        $photo = $this->photo();
        $as = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN);

        $response = $as->putJson($url, self::draft(0, ['title' => ' Over ons ', 'intro' => "Regel\r\ntwee", 'image_media_id' => $photo->id, 'blocks' => [
            ['id' => 'b0123456789ab', 'type' => 'tekst', 'data' => ['html' => '<p onclick="x()">Hallo</p><script>x</script>'], 'style' => ['breedte' => 'vol', 'achtergrond' => 'paars']],
            ['type' => 'video', 'data' => ['youtube' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=3']],
            ['type' => 'knoppen', 'data' => ['knoppen' => [['tekst' => 'Mee', 'link' => '/reis/', 'stijl' => 'raar'], ['tekst' => '', 'link' => '']]]],
            ['type' => 'galerij', 'data' => ['fotos' => [$photo->id, $photo->id]]],
        ]]))->assertOk();
        $response->assertJsonPath('draft_version', 1)
            ->assertJsonPath('state.title', 'Over ons')
            ->assertJsonPath('state.intro', "Regel\ntwee")
            ->assertJsonPath('state.blocks.0.id', 'b0123456789ab')
            ->assertJsonPath('state.blocks.0.data.html', '<p>Hallo</p>')
            ->assertJsonPath('state.blocks.0.style.breedte', 'vol')
            ->assertJsonPath('state.blocks.0.style.achtergrond', 'geen')
            ->assertJsonPath('state.blocks.1.data.youtube', 'dQw4w9WgXcQ')
            ->assertJsonPath('state.blocks.2.data.knoppen', [['tekst' => 'Mee', 'link' => '/reis/', 'stijl' => 'vol']])
            ->assertJsonPath('state.blocks.3.data.fotos', [$photo->id])
            ->assertJsonPath('photos.'.$photo->id.'.title', 'Kampvuur');
        $this->assertMatchesRegularExpression('/^b[0-9a-f]{12}$/', implode('', array_filter([$response->json('state.blocks.1.id')], 'is_string')));

        // An old version is refused; nothing changes.
        $as->putJson($url, self::draft(0, ['title' => 'Oud']))->assertStatus(409);
        $as->getJson(self::URL.'/'.$id)->assertJsonPath('state.title', 'Over ons');

        // Errors per field of a block, together.
        $this->lastResponse = $as->putJson($url, self::draft(1, ['blocks' => [
            ['type' => 'kop', 'data' => ['titel' => '']],
            ['type' => 'knoppen', 'data' => ['knoppen' => [['tekst' => 'Ga', 'link' => 'javascript:alert(1)']]]],
            ['type' => 'video', 'data' => ['youtube' => 'https://vimeo.com/1']],
            ['type' => 'home-slider', 'data' => []],
            ['type' => 'raket'],
            ['type' => 'banner', 'data' => ['titel' => 'B', 'knoptekst' => 'Kom']],
            ['type' => 'tekst', 'data' => ['html' => str_repeat('é', 100_001)]],
        ]]))->assertUnprocessable()->assertJsonValidationErrors([
            'blocks.0.titel', 'blocks.1.knoppen.0.link', 'blocks.2.youtube', 'blocks.3.type', 'blocks.4.type', 'blocks.5.link', 'blocks.6.html',
        ]);
        $this->assertSame('Dit blok kan alleen op de homepage.', $this->lastErrors()['blocks.3.type'][0] ?? null);

        $as->putJson($url, self::draft(1, ['blocks' => array_fill(0, 6, ['type' => 'reizen'])]))->assertUnprocessable()->assertJsonValidationErrors('blocks');
        $as->putJson($url, self::draft(1, ['blocks' => array_fill(0, 61, ['type' => 'tekst'])]))->assertUnprocessable()->assertJsonValidationErrors('blocks');
        $as->putJson($url, self::draft(1, ['blocks' => [['type' => 'tekst'], ['type' => 'afbeelding', 'data' => ['foto' => (string) Str::uuid()]]]]))->assertUnprocessable()->assertJsonValidationErrors('blocks.1.foto');
        $as->putJson($url, self::draft(1, ['image_media_id' => $this->photo(MediaStatus::Processing)->id]))->assertUnprocessable()->assertJsonValidationErrors('image_media_id');
        $as->putJson($url, self::draft(1, ['blocks' => 'geen lijst']))->assertUnprocessable()->assertJsonValidationErrors('blocks');
        $as->putJson($url, ['draft_version' => 1])->assertUnprocessable()->assertJsonValidationErrors(['title', 'blocks']);
        $this->assertSame(1, Page::query()->findOrFail($id)->draft_version);
        $this->assertSame(1, AuditEntry::query()->where('action', 'page.draft_saved')->count());
    }

    public function test_publishing_makes_a_version_and_a_version_can_come_back_as_concept(): void
    {
        $editor = $this->editor();
        $id = $this->createId($editor, ['title' => 'Over ons', 'slug' => 'over-ons']);
        $as = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN);
        $as->putJson(self::URL.'/'.$id.'/concept', self::draft(0, ['blocks' => [['type' => 'citaat', 'data' => ['tekst' => 'Eerste']]]]))->assertOk();

        $as->postJson(self::URL.'/'.$id.'/publiceren', ['draft_version' => 0])->assertStatus(409);
        $as->postJson(self::URL.'/'.$id.'/publiceren', ['draft_version' => 1, 'note' => 'Eerste versie'])->assertOk()
            ->assertJsonPath('published', true)->assertJsonPath('has_draft', false)->assertJsonPath('draft_version', 2)
            ->assertJsonPath('revisions.0.version', 1)->assertJsonPath('revisions.0.note', 'Eerste versie')
            ->assertJsonPath('revisions.0.published_by', $editor->name);
        $page = Page::query()->findOrFail($id);
        $this->assertTrue($page->managed_in_crm);
        $this->assertEquals([['tekst' => 'Eerste', 'bron' => '']], array_column($page->blocks, 'data'));

        $as->putJson(self::URL.'/'.$id.'/concept', self::draft(2, ['title' => 'Nieuw', 'blocks' => []]))->assertOk();
        $this->assertSame('Over ons', Page::query()->findOrFail($id)->title);
        $as->deleteJson(self::URL.'/'.$id.'/concept', ['draft_version' => 3])->assertOk()
            ->assertJsonPath('has_draft', false)->assertJsonPath('state.title', 'Over ons');

        $as->postJson(self::URL.'/'.$id.'/publiceren', ['draft_version' => 4])->assertOk()->assertJsonPath('revisions.0.version', 2);
        $first = PageRevision::query()->where('page_id', $id)->where('version', 1)->firstOrFail()->id;
        $as->postJson(self::URL.'/'.$id.'/versies/'.$first.'/terugzetten', ['draft_version' => 5])->assertOk()
            ->assertJsonPath('has_draft', true)->assertJsonPath('state.blocks.0.data.tekst', 'Eerste');
        $this->assertSame(['page.draft_saved', 'page.published', 'page.draft_saved', 'page.draft_discarded', 'page.published', 'page.revision_restored'],
            AuditEntry::query()->where('action', 'like', 'page.%')->where('action', '<>', 'page.created')->orderBy('occurred_at')->pluck('action')->all());
        $this->assertSame('Pagina gepubliceerd', app(AuditLabels::class)->action('page.published'));
    }

    public function test_online_only_after_a_publication_and_an_imported_text_counts(): void
    {
        $editor = $this->editor();
        $id = $this->createId($editor, ['title' => 'Leeg', 'slug' => 'leeg']);
        $as = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN);
        $as->patchJson(self::URL.'/'.$id.'/online', ['online' => true])->assertUnprocessable()->assertJsonValidationErrors('published');

        $imported = Page::query()->create(['path' => '/oud/', 'title' => 'Oud']);
        $imported->body_html = '<p>Uit de import</p>';
        $imported->save();
        $as->getJson(self::URL.'/'.$imported->id)->assertOk()->assertJsonPath('state.blocks.0.type', 'tekst')
            ->assertJsonPath('state.blocks.0.data.html', '<p>Uit de import</p>');
        $as->patchJson(self::URL.'/'.$imported->id.'/online', ['online' => true])->assertOk()->assertJsonPath('published', true);
        $as->patchJson(self::URL.'/'.$imported->id.'/online', ['online' => true])->assertOk();
        $as->patchJson(self::URL.'/'.$imported->id.'/online', ['online' => false])->assertOk()->assertJsonPath('published', false);
        $this->assertSame(2, AuditEntry::query()->whereIn('action', ['page.online', 'page.offline'])->count());
    }

    public function test_a_new_address_moves_the_tree_and_leaves_301s(): void
    {
        $editor = $this->editor();
        $as = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN);
        $top = $this->createId($editor, ['title' => 'Avanta', 'slug' => 'avanta']);
        $child = $this->createId($editor, ['title' => 'Voorpret', 'slug' => 'voorpret', 'parent_id' => $top]);
        $other = $this->createId($editor, ['title' => 'Over', 'slug' => 'over']);

        $as->patchJson(self::URL.'/'.$top.'/adres', ['slug' => 'avanta-reizen'])->assertOk()->assertJsonPath('path', '/avanta-reizen/');
        $this->assertSame('/avanta-reizen/voorpret/', Page::query()->findOrFail($child)->path);
        $this->assertSame(['/avanta/' => '/avanta-reizen/', '/avanta/voorpret/' => '/avanta-reizen/voorpret/'],
            self::redirects());

        // Under another page, and back: the chain stays short and never loops.
        $as->patchJson(self::URL.'/'.$top.'/adres', ['slug' => 'avanta', 'parent_id' => $other])->assertOk()->assertJsonPath('path', '/over/avanta/');
        $as->patchJson(self::URL.'/'.$top.'/adres', ['slug' => 'avanta'])->assertOk()->assertJsonPath('path', '/avanta/');
        $this->assertSame([
            '/avanta-reizen/' => '/avanta/', '/avanta-reizen/voorpret/' => '/avanta/voorpret/',
            '/over/avanta/' => '/avanta/', '/over/avanta/voorpret/' => '/avanta/voorpret/',
        ], self::redirects());

        $as->patchJson(self::URL.'/'.$top.'/adres', ['slug' => 'x', 'parent_id' => $child])->assertUnprocessable()->assertJsonValidationErrors('parent_id');
        $as->patchJson(self::URL.'/'.$top.'/adres', ['slug' => 'over'])->assertUnprocessable()->assertJsonPath('errors.slug.0', 'Op dit adres staat al een pagina.');
        $as->patchJson(self::URL.'/'.$top.'/adres', ['slug' => 'api'])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $home = $this->createId($editor, ['title' => 'Home', 'homepage' => true]);
        $as->patchJson(self::URL.'/'.$home.'/adres', ['slug' => 'home'])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->assertSame(3, AuditEntry::query()->where('action', 'page.moved')->count());
    }

    public function test_only_a_page_without_subpages_can_be_deleted_and_never_the_homepage(): void
    {
        $editor = $this->editor();
        $as = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN);
        $top = $this->createId($editor, ['title' => 'Avanta', 'slug' => 'avanta']);
        $child = $this->createId($editor, ['title' => 'Voorpret', 'slug' => 'voorpret', 'parent_id' => $top]);
        $home = $this->createId($editor, ['title' => 'Home', 'homepage' => true]);

        $as->deleteJson(self::URL.'/'.$top)->assertUnprocessable()->assertJsonValidationErrors('page');
        $as->deleteJson(self::URL.'/'.$home)->assertUnprocessable()->assertJsonValidationErrors('page');
        $as->deleteJson(self::URL.'/'.$child)->assertNoContent();
        $as->deleteJson(self::URL.'/'.$top)->assertNoContent();
        $this->assertSame(['/'], Page::query()->pluck('path')->all());
        // The deleted addresses lead to the page above (a chain is shortened), never to a 404.
        $this->assertSame(['/avanta/' => '/', '/avanta/voorpret/' => '/'], self::redirects());
        $again = $this->createId($editor, ['title' => 'Avanta', 'slug' => 'avanta']);
        $this->assertCount(2, self::redirects());
        $as->postJson(self::URL.'/'.$again.'/publiceren', ['draft_version' => 0])->assertOk();
        $this->assertSame(['/avanta/voorpret/' => '/'], self::redirects());
        $this->assertSame(2, AuditEntry::query()->where('action', 'page.deleted')->count());
    }

    public function test_the_homepage_accepts_homepage_blocks(): void
    {
        $editor = $this->editor();
        $id = $this->createId($editor, ['title' => 'Home', 'homepage' => true]);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->putJson(self::URL.'/'.$id.'/concept', self::draft(0, ['title' => 'Home', 'blocks' => [
            ['type' => 'home-zoekbalk'],
            ['type' => 'home-slider', 'data' => ['dias' => [['titel' => 'Op reis', 'knoptekst' => 'Bekijk', 'link' => '/reis/', 'youtube' => 'youtu.be/x']]]],
        ]]))->assertUnprocessable()->assertJsonValidationErrors(['blocks.1.dias.0.youtube']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->putJson(self::URL.'/'.$id.'/concept', self::draft(0, ['title' => 'Home', 'blocks' => [
            ['type' => 'home-zoekbalk'],
            ['type' => 'home-slider', 'data' => ['dias' => [['titel' => 'Op reis', 'knoptekst' => 'Bekijk', 'link' => '/reis/', 'youtube' => 'https://youtu.be/dQw4w9WgXcQ']]]],
        ]]))->assertOk()->assertJsonPath('state.blocks.1.data.dias.0.youtube', 'dQw4w9WgXcQ');
    }

    public function test_every_block_type_has_data_and_style_as_an_object_also_without_fields(): void
    {
        $page = Page::query()->create(['path' => '/', 'title' => 'Home']);
        $page->blocks = array_map(fn (string $type): array => ['id' => 'b'.substr(md5($type), 0, 12), 'type' => $type, 'data' => [], 'style' => []],
            array_keys(BlockCatalog::types()));
        $page->save();

        $body = json_decode((string) $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'/'.$page->id)->assertOk()->getContent());
        $this->assertInstanceOf(\stdClass::class, $body);
        $this->assertInstanceOf(\stdClass::class, $body->state);
        $this->assertIsArray($body->state->blocks);
        $this->assertCount(count(BlockCatalog::types()), $body->state->blocks);
        foreach ($body->state->blocks as $block) {
            $this->assertInstanceOf(\stdClass::class, $block);
            $this->assertInstanceOf(\stdClass::class, $block->data);
            $this->assertInstanceOf(\stdClass::class, $block->style);
        }
    }

    public function test_the_first_publication_keeps_the_imported_state_as_version_0(): void
    {
        $page = Page::query()->create(['path' => '/oud/', 'title' => 'Oud']);
        $page->body_html = '<p>Uit de import <img src="/media/a.webp" alt="" /></p>';
        $page->published = true;
        $page->save();
        $as = $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN);
        $url = self::URL.'/'.$page->id;
        $as->putJson($url.'/concept', self::draft(0, ['title' => 'Nieuw', 'blocks' => []]))->assertOk();
        $as->postJson($url.'/publiceren', ['draft_version' => 1])->assertOk()->assertJsonCount(2, 'revisions')
            ->assertJsonPath('revisions.0.version', 1)->assertJsonPath('revisions.1.version', 0)->assertJsonPath('revisions.1.published_by', null);
        $as->postJson($url.'/publiceren', ['draft_version' => 2])->assertOk()->assertJsonCount(3, 'revisions');
        foreach (range(3, 22) as $version) {
            $as->postJson($url.'/publiceren', ['draft_version' => $version])->assertOk();
        }
        $as->getJson($url)->assertOk()->assertJsonCount(20, 'revisions')->assertJsonPath('revisions.0.version', 22)
            ->assertJsonPath('revisions.18.version', 4)->assertJsonPath('revisions.19.version', 0);
        $imported = PageRevision::query()->where('page_id', $page->id)->where('version', 0)->firstOrFail();
        $as->postJson($url.'/versies/'.$imported->id.'/terugzetten', ['draft_version' => 23])->assertOk()
            ->assertJsonPath('state.title', 'Oud')->assertJsonPath('state.blocks.0.data.html', '<p>Uit de import <img src="/media/a.webp" alt="" /></p>');
    }

    public function test_a_page_that_is_gone_answers_in_dutch_without_the_class_name(): void
    {
        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'/'.Str::uuid())
            ->assertNotFound()->assertExactJson(['message' => 'Dit bestaat niet (meer).']);
    }

    public function test_the_addresses_of_the_new_screens_are_taken(): void
    {
        foreach (['nieuw', 'inloggen', 'wachtwoord-instellen', 'wachtwoord-herstellen', 'wachtwoord-vergeten', 'betalen', 'spa-assets', 'assets'] as $slug) {
            $this->assertTrue(PagePath::isReserved($slug), $slug);
        }
        $this->assertFalse(PagePath::isReserved('over-ons'));
    }
}
