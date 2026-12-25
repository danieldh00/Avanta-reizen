<?php

namespace Tests\Feature\Cms;

use App\Domains\Audit\AuditEntry;
use App\Domains\Blog\Post;
use App\Domains\Cms\PostTerm;
use App\Domains\Cms\PostTermKind;
use App\Domains\Media\MediaStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\ApiContract;
use Tests\TestCase;

/**
 * Blog categories and tags over the API: rights, slugs per kind, the fixed kind, photo, delete and the limit.
 */
class PostTermsApiTest extends TestCase
{
    use CmsTestHelpers;
    use RefreshDatabase;

    private const URL = '/api/blog/categorieen-en-tags';

    private function term(string $name, PostTermKind $kind = PostTermKind::Category): PostTerm
    {
        return PostTerm::create(['kind' => $kind, 'name' => $name, 'slug' => Str::slug($name)]);
    }

    public function test_every_route_needs_a_session_and_the_right_content(): void
    {
        $term = $this->term('Reisverhalen');
        $routes = [['getJson', self::URL], ['postJson', self::URL], ['getJson', self::URL.'/'.$term->id], ['patchJson', self::URL.'/'.$term->id],
            ['deleteJson', self::URL.'/'.$term->id], ['putJson', self::URL.'/'.$term->id.'/foto']];
        foreach ($routes as [$method, $url]) {
            $this->withHeaders(self::SPA_ORIGIN)->{$method}($url, [])->assertUnauthorized();
        }
        $accountant = $this->accountant();
        foreach ($routes as [$method, $url]) {
            $this->actingAs($accountant)->withHeaders(self::SPA_ORIGIN)->{$method}($url, [])->assertForbidden();
        }
        $editor = $this->editor();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'/'.Str::uuid())->assertNotFound();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->deleteJson(self::URL.'/'.Str::uuid())->assertNotFound();
        $this->assertDatabaseHas('post_terms', ['id' => $term->id]);
    }

    public function test_terms_are_listed_and_filtered_by_kind(): void
    {
        $this->term('Reisverhalen');
        $this->term('Afrika', PostTermKind::Tag);
        $editor = $this->editor();

        $all = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson(self::URL)->assertOk();
        ApiContract::assertMatches($all, 'cms.post-terms.index');
        $this->assertSame(['categorie', 'tag'], $all->collect('data')->pluck('kind')->all());
        $all->assertJsonPath('data.0.path', '/category/reisverhalen/')->assertJsonPath('data.1.path', '/tag/afrika/');
        $tags = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'?soort=tag')->assertOk();
        $this->assertSame(['Afrika'], $tags->collect('data')->pluck('name')->all());
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'?soort=x')->assertUnprocessable();
    }

    public function test_a_term_gets_a_slug_from_its_name_unique_per_kind(): void
    {
        $editor = $this->editor();
        $this->term('Reisverhalen');
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, ['kind' => 'categorie', 'name' => 'Reisverhalen'])
            ->assertUnprocessable()->assertJsonValidationErrors(['slug']);
        $response = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, ['kind' => 'tag', 'name' => ' Reisverhalen ', 'intro' => 'Over reizen.'])
            ->assertCreated()->assertJsonPath('slug', 'reisverhalen')->assertJsonPath('name', 'Reisverhalen')->assertJsonPath('intro', 'Over reizen.');
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, ['kind' => 'tag', 'name' => '!!!'])
            ->assertUnprocessable()->assertJsonValidationErrors(['slug']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, ['kind' => 'tag', 'name' => 'x', 'slug' => 'Geen Slug'])
            ->assertUnprocessable()->assertJsonValidationErrors(['slug']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, ['kind' => 'rubriek', 'name' => 'x'])
            ->assertUnprocessable()->assertJsonValidationErrors(['kind']);
        $this->assertSame(1, AuditEntry::query()->where('action', 'post_term.created')->where('subject_id', $response->json('id'))->count());
    }

    public function test_a_term_changes_but_keeps_its_kind(): void
    {
        $editor = $this->editor();
        $term = $this->term('Reisverhalen');
        $this->term('Nieuws');

        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson(self::URL.'/'.$term->id, ['kind' => 'tag'])
            ->assertUnprocessable()->assertJsonValidationErrors(['kind']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson(self::URL.'/'.$term->id, ['slug' => 'nieuws'])
            ->assertUnprocessable()->assertJsonValidationErrors(['slug']);
        // A changed name keeps the slug; an emptied slug is made from the (new) name.
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson(self::URL.'/'.$term->id, ['name' => 'Verhalen van onderweg', 'sort_order' => 3])
            ->assertOk()->assertJsonPath('slug', 'reisverhalen')->assertJsonPath('sort_order', 3);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson(self::URL.'/'.$term->id, ['slug' => ''])
            ->assertOk()->assertJsonPath('slug', 'verhalen-van-onderweg')->assertJsonPath('kind', 'categorie');
        $show = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'/'.$term->id)->assertOk()->assertJsonPath('name', 'Verhalen van onderweg');
        ApiContract::assertMatches($show, 'cms.post-terms.show');
        $this->assertSame(2, AuditEntry::query()->where('action', 'post_term.updated')->count());
    }

    public function test_a_photo_is_chosen_and_the_term_deleted(): void
    {
        $editor = $this->editor();
        $term = $this->term('Reisverhalen');
        $photo = $this->photo();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->putJson(self::URL.'/'.$term->id.'/foto', ['media_id' => $photo->id])
            ->assertOk()->assertJsonPath('image.id', $photo->id);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->putJson(self::URL.'/'.$term->id.'/foto', ['media_id' => $this->photo(MediaStatus::Failed)->id])
            ->assertUnprocessable();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->deleteJson(self::URL.'/'.$term->id)->assertNoContent();
        $this->assertDatabaseMissing('post_terms', ['id' => $term->id]);
        $this->assertSame(1, AuditEntry::query()->where('action', 'post_term.deleted')->count());
    }

    public function test_the_number_of_terms_per_kind_is_limited(): void
    {
        $rows = [];
        for ($index = 0; $index < PostTerm::MAX_PER_KIND; $index++) {
            $rows[] = ['id' => (string) Str::uuid7(), 'kind' => 'tag', 'slug' => 'tag-'.$index, 'name' => 'Tag '.$index, 'created_at' => now(), 'updated_at' => now()];
        }
        PostTerm::query()->insert($rows);
        $editor = $this->editor();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, ['kind' => 'tag', 'name' => 'Te veel'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, ['kind' => 'categorie', 'name' => 'Nul', 'intro' => "Nul\0teken"])
            ->assertUnprocessable()->assertJsonValidationErrors(['intro']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, ['kind' => 'categorie', 'name' => 'Nog plek'])->assertCreated();
    }

    public function test_a_changed_or_deleted_term_leaves_a_redirect(): void
    {
        $editor = $this->editor();
        $term = $this->term('Reisverhalen');
        $old = $term->ownPublicPath();

        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson(self::URL.'/'.$term->id, ['slug' => 'verhalen'])->assertOk();
        $new = $term->refresh()->ownPublicPath();
        $this->assertDatabaseHas('redirects', ['from_path' => $old, 'to_url' => $new]);

        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->deleteJson(self::URL.'/'.$term->id)->assertNoContent();
        $this->assertDatabaseHas('redirects', ['from_path' => $new, 'to_url' => Post::OVERVIEW]);
    }
}
