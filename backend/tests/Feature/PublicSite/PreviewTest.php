<?php

namespace Tests\Feature\PublicSite;

use App\Domains\Blog\Post;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Pages\Page;
use App\Domains\PublicSite\PreviewLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The preview of a concept: an address only for who may edit content, the concept only behind that address and only
 * for a short time; the published content stays what it was.
 */
class PreviewTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private function page(): Page
    {
        $page = new Page(['path' => '/over-ons/', 'title' => 'Over ons']);
        $page->forceFill(['published' => true, 'managed_in_crm' => true, 'draft' => ['title' => 'Over ons (nieuw)', 'pretitle' => 'Wie wij zijn',
            'blocks' => [['id' => 'b0123456789a', 'type' => 'tekst', 'data' => ['html' => '<p>Concepttekst</p>'], 'style' => []]]]]);
        $page->save();

        return $page;
    }

    /** The API address that belongs to the site address the editor got. */
    private function previewUrl(string $url): string
    {
        $path = $this->actingAs(User::factory()->role(Role::Editor)->create())->withHeaders(self::SPA_ORIGIN)
            ->postJson($url)->assertCreated()->json('path');
        $this->assertIsString($path);
        $this->assertMatchesRegularExpression('#^/voorbeeld/[A-Za-z0-9]{43}/$#', $path);

        return '/api/public'.rtrim($path, '/');
    }

    public function test_only_who_may_edit_content_gets_an_address(): void
    {
        $page = $this->page();
        $post = Post::query()->create(['slug' => 'terug', 'title' => 'Terug']);
        $urls = ['/api/paginas/'.$page->id.'/voorbeeld', '/api/blog/'.$post->id.'/voorbeeld'];
        $this->withHeaders(self::SPA_ORIGIN);
        foreach ($urls as $url) {
            $this->postJson($url)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->role(Role::Accounting)->create());
        foreach ($urls as $url) {
            $this->postJson($url)->assertForbidden();
        }
        $editor = $this->actingAs(User::factory()->role(Role::Editor)->create());
        $editor->postJson('/api/paginas/'.Str::uuid().'/voorbeeld')->assertNotFound();
        $editor->postJson('/api/blog/'.Str::uuid().'/voorbeeld')->assertNotFound();
    }

    public function test_the_address_shows_the_concept_of_a_page_and_the_site_keeps_the_published_page(): void
    {
        $page = $this->page();
        $url = $this->previewUrl('/api/paginas/'.$page->id.'/voorbeeld');

        $response = $this->getJson($url)->assertOk()->assertJsonPath('kind', 'page')->assertJsonPath('concept', true)
            ->assertJsonPath('edit_path', '/app/paginas/'.$page->id)->assertJsonPath('content.title', 'Over ons (nieuw)')
            ->assertJsonPath('content.pretitle', 'Wie wij zijn')->assertJsonPath('content.blocks.0.data.html', '<p>Concepttekst</p>');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->getJson('/api/public/paginas?pad='.urlencode('/over-ons/'))->assertOk()->assertJsonPath('title', 'Over ons')->assertJsonPath('blocks', []);
    }

    public function test_an_offline_post_without_a_concept_can_be_seen_too(): void
    {
        $post = Post::query()->create(['slug' => 'terug', 'title' => 'Terug']);
        $url = $this->previewUrl('/api/blog/'.$post->id.'/voorbeeld');

        $this->getJson($url)->assertOk()->assertJsonPath('kind', 'post')->assertJsonPath('concept', false)
            ->assertJsonPath('edit_path', '/app/blog/'.$post->id)->assertJsonPath('content.title', 'Terug');
        $this->getJson('/api/public/blog/bericht/terug')->assertNotFound();
    }

    public function test_the_address_expires_and_another_token_or_deleted_content_is_not_found(): void
    {
        $page = $this->page();
        $url = $this->previewUrl('/api/paginas/'.$page->id.'/voorbeeld');
        $this->getJson('/api/public/voorbeeld/'.Str::random(PreviewLinks::TOKEN_LENGTH))->assertNotFound();
        $this->getJson('/api/public/voorbeeld/kort')->assertNotFound();

        $this->travel(PreviewLinks::MINUTES - 1)->minutes();
        $this->getJson($url)->assertOk();
        $this->travel(2)->minutes();
        $this->getJson($url)->assertNotFound();

        $second = $this->previewUrl('/api/paginas/'.$page->id.'/voorbeeld');
        $page->delete();
        $this->getJson($second)->assertNotFound();
    }
}
