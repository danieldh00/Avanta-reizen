<?php

namespace Tests\Feature\Cms;

use App\Domains\Audit\AuditEntry;
use App\Domains\Media\MediaStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ApiContract;
use Tests\TestCase;

/**
 * List page headers over the API: rights, the five seeded headers, changing texts and choosing a photo.
 */
class ListHeadersApiTest extends TestCase
{
    use CmsTestHelpers;
    use RefreshDatabase;

    public function test_every_route_needs_a_session_and_the_right_content(): void
    {
        $routes = [['getJson', '/api/lijstpaginas'], ['getJson', '/api/lijstpaginas/faq'], ['patchJson', '/api/lijstpaginas/faq'], ['putJson', '/api/lijstpaginas/faq/foto']];
        foreach ($routes as [$method, $url]) {
            $this->withHeaders(self::SPA_ORIGIN)->{$method}($url, [])->assertUnauthorized();
        }
        $accountant = $this->accountant();
        foreach ($routes as [$method, $url]) {
            $this->actingAs($accountant)->withHeaders(self::SPA_ORIGIN)->{$method}($url, ['title' => 'x', 'media_id' => null])->assertForbidden();
        }
        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)->getJson('/api/lijstpaginas/onbekend')->assertNotFound();
        $this->assertDatabaseHas('list_headers', ['key' => 'faq', 'title' => 'Veelgestelde vragen']);
    }

    public function test_the_five_headers_are_listed_in_a_fixed_order(): void
    {
        $response = $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)->getJson('/api/lijstpaginas')->assertOk();

        $this->assertSame(['reis', 'reisleider', 'blog', 'faq', 'aanmelden'], $response->collect('data')->pluck('key')->all());
        $response->assertJsonPath('data.0.title', 'Ons reisaanbod')->assertJsonPath('data.0.path', '/reis/')
            ->assertJsonPath('data.4.path', '')->assertJsonPath('data.4.label', 'Aanmelden (formulier bij een reis)')
            ->assertJsonPath('data.0.image', null);
    }

    public function test_texts_change_and_the_title_stays_filled(): void
    {
        $editor = $this->editor();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/lijstpaginas/blog', ['pretitle' => null, 'title' => ' Verhalen ', 'introduction' => 'Lees mee.'])
            ->assertOk()->assertJsonPath('pretitle', '')->assertJsonPath('title', 'Verhalen')->assertJsonPath('introduction', 'Lees mee.');
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/lijstpaginas/blog', ['title' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors(['title']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/lijstpaginas/blog', ['introduction' => str_repeat('a', 401)])
            ->assertUnprocessable()->assertJsonValidationErrors(['introduction']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/lijstpaginas/blog', ['introduction' => "Nul\0teken"])
            ->assertUnprocessable()->assertJsonValidationErrors(['introduction']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/lijstpaginas/blog', ['title' => 'Verhalen'])->assertOk();
        $this->assertSame(1, AuditEntry::query()->where('action', 'list_header.updated')->count());
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson('/api/lijstpaginas/blog')->assertOk()->assertJsonPath('title', 'Verhalen');
    }

    public function test_a_photo_from_the_library_is_chosen_and_removed(): void
    {
        $editor = $this->editor();
        $photo = $this->photo();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->putJson('/api/lijstpaginas/reis/foto', ['media_id' => $photo->id])
            ->assertOk()->assertJsonPath('image.id', $photo->id)->assertJsonPath('image.title', 'Kampvuur');
        ApiContract::assertMatches($this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson('/api/lijstpaginas')->assertOk(), 'cms.list-headers.index');
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->putJson('/api/lijstpaginas/reis/foto', ['media_id' => $this->photo(MediaStatus::Processing)->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['media_id']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->putJson('/api/lijstpaginas/reis/foto', [])
            ->assertUnprocessable()->assertJsonValidationErrors(['media_id']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->putJson('/api/lijstpaginas/reis/foto', ['media_id' => null])
            ->assertOk()->assertJsonPath('image', null);
        $this->assertSame(2, AuditEntry::query()->where('action', 'list_header.image_set')->count());

        // Deleting the photo from the library empties the header photo.
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->putJson('/api/lijstpaginas/reis/foto', ['media_id' => $photo->id])->assertOk();
        $photo->delete();
        $this->assertDatabaseHas('list_headers', ['key' => 'reis', 'image_media_id' => null]);
    }
}
