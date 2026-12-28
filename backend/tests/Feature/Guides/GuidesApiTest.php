<?php

namespace Tests\Feature\Guides;

use App\Domains\Audit\AuditEntry;
use App\Domains\Audit\AuditLabels;
use App\Domains\Guides\Guide;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Media\Media;
use App\Domains\Media\MediaSource;
use App\Domains\Media\MediaStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Reisleiders over the API: rights, list and search, create with a derived address, change, photos, gallery, delete.
 */
class GuidesApiTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private const URL = '/api/reisleiders';

    private function office(): User
    {
        return User::factory()->role(Role::Office)->create();
    }

    private function photo(string $title = 'Kampvuur', MediaStatus $status = MediaStatus::Ready): Media
    {
        $media = new Media(['title' => $title, 'alt_text' => 'Vuur']);
        $media->source = MediaSource::Upload;
        $media->status = $status;
        $media->variants = [400 => 'ab/'.Str::random(6).'-400.webp'];
        $media->save();

        return $media;
    }

    private function guide(string $name = 'Martijn', int $sortOrder = 1, string $surname = ''): Guide
    {
        $guide = new Guide(['name' => $name, 'surname' => $surname, 'slug' => Str::slug($name.' '.$surname), 'sort_order' => $sortOrder]);
        $guide->save();

        return $guide;
    }

    public function test_the_screen_needs_a_session_and_the_right_reizen(): void
    {
        $guide = $this->guide();
        $url = self::URL.'/'.$guide->id;
        $this->withHeaders(self::SPA_ORIGIN)->getJson(self::URL)->assertUnauthorized();
        $this->withHeaders(self::SPA_ORIGIN)->putJson($url.'/galerij', ['media_ids' => []])->assertUnauthorized();

        // The editor has media and content, but not "reizen".
        $editor = User::factory()->role(Role::Editor)->create();
        $as = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN);
        $as->getJson(self::URL)->assertForbidden();
        $as->getJson($url)->assertForbidden();
        $as->postJson(self::URL, ['name' => 'x'])->assertForbidden();
        $as->patchJson($url, ['name' => 'x'])->assertForbidden();
        $as->deleteJson($url)->assertForbidden();
        $as->putJson($url.'/foto/portret', ['media_id' => null])->assertForbidden();
        $as->putJson($url.'/galerij', ['media_ids' => []])->assertForbidden();
        $this->assertDatabaseHas('guides', ['id' => $guide->id, 'name' => 'Martijn']);
    }

    public function test_an_unknown_or_malformed_id_or_photo_kind_answers_404(): void
    {
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);
        $as->getJson(self::URL.'/'.Str::uuid())->assertNotFound();
        $as->getJson(self::URL.'/123')->assertNotFound();
        $as->putJson(self::URL.'/'.$this->guide()->id.'/foto/achtergrond', ['media_id' => null])->assertNotFound();
    }

    public function test_the_list_follows_the_order_of_the_site_and_searches_names(): void
    {
        $this->guide('Zara', 2);
        $this->guide('Anna', 2, 'de Vries');
        $first = $this->guide('Pieter', 1);
        $portrait = $this->photo('Portret Pieter');
        $first->portrait_media_id = $portrait->id;
        $first->save();

        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);
        $items = $as->getJson(self::URL)->assertOk()->collect('items');
        $this->assertSame(['Pieter', 'Anna', 'Zara'], $items->pluck('name')->all());
        $this->assertSame($portrait->id, $items->pluck('portrait.id')->first());
        $first = $items->first();
        $this->assertIsArray($first);
        $this->assertSame(['id', 'slug', 'name', 'surname', 'published', 'sort_order', 'portrait'], array_keys($first));

        $this->assertSame(['Anna'], $as->getJson(self::URL.'?zoek=anna%20de%20v')->collect('items')->pluck('name')->all());
        $this->assertSame([], $as->getJson(self::URL.'?zoek=%25')->collect('items')->all());
    }

    public function test_a_new_guide_gets_an_address_from_the_name_starts_offline_and_comes_last(): void
    {
        $this->guide('Martijn', 7);
        $office = $this->office();
        $response = $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, ['name' => '  Anne-Marie Ötzi '])
            ->assertCreated()
            ->assertJsonPath('name', 'Anne-Marie Ötzi')
            ->assertJsonPath('slug', 'anne-marie-otzi')
            ->assertJsonPath('published', false)
            ->assertJsonPath('sort_order', 8)
            ->assertJsonPath('gallery', []);
        $id = $response->json('id');

        $entry = AuditEntry::query()->where('action', 'guide.created')->sole();
        $this->assertSame($office->id, $entry->actor_id);
        $this->assertSame($id, $entry->subject_id);
        $this->assertSame('Reisleider aangemaakt', app(AuditLabels::class)->action('guide.created'));
        $this->assertSame('Reisleider', app(AuditLabels::class)->subjectLabel(Guide::class));
    }

    public function test_invalid_input_gets_field_errors(): void
    {
        $this->guide('Martijn');
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);
        $as->postJson(self::URL, [])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $as->postJson(self::URL, ['name' => 'Martijn'])->assertUnprocessable()
            ->assertJsonPath('errors.slug.0', 'Dit adres is al in gebruik; vul een ander in.');
        $as->postJson(self::URL, ['name' => '!!!'])->assertUnprocessable()->assertJsonValidationErrors(['slug']);
        $as->postJson(self::URL, ['name' => '<b>Jan</b>'])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $as->postJson(self::URL, ['name' => 'Jan', 'slug' => 'Jan Smit'])->assertUnprocessable()->assertJsonValidationErrors(['slug']);

        // An address made from a long name keeps the limit of a typed one and does not end in a hyphen.
        $long = str_repeat('a', 79).' bcd';
        $as->postJson(self::URL, ['name' => $long])->assertCreated()->assertJsonPath('slug', str_repeat('a', 79));

        $guide = $this->guide('Kees', 2);
        $as->patchJson(self::URL.'/'.$guide->id, ['since' => '15', 'quote' => str_repeat('a', 401), 'sort_order' => 1_000_000, 'slug' => 'martijn'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['since', 'quote', 'sort_order', 'slug'])
            ->assertJsonPath('errors.since.0', 'Vul een jaartal in (bijv. 2015).');
    }

    public function test_the_profile_can_be_changed_and_only_a_change_is_audited(): void
    {
        $guide = $this->guide('Martijn');
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);
        $as->patchJson(self::URL.'/'.$guide->id, [
            'surname' => ' Jansen ', 'city' => 'Zwolle', 'since' => '2015', 'quote' => 'Op pad!', 'intro' => "Regel 1\nRegel 2",
            'gallery_title' => 'Onderweg', 'gallery_subtitle' => null, 'published' => true, 'sort_order' => -3, 'slug' => 'martijn-jansen',
        ])->assertOk()
            ->assertJsonPath('surname', 'Jansen')
            ->assertJsonPath('intro', "Regel 1\nRegel 2")
            ->assertJsonPath('gallery_subtitle', '')
            ->assertJsonPath('published', true)
            ->assertJsonPath('slug', 'martijn-jansen');
        $this->assertSame(1, AuditEntry::query()->where('action', 'guide.updated')->count());

        // The same values again change nothing.
        $as->patchJson(self::URL.'/'.$guide->id, ['city' => 'Zwolle'])->assertOk();
        $this->assertSame(1, AuditEntry::query()->where('action', 'guide.updated')->count());

        // An emptied address is made from the first name again.
        $as->patchJson(self::URL.'/'.$guide->id, ['slug' => ''])->assertOk()->assertJsonPath('slug', 'martijn');
    }

    public function test_the_text_is_cleaned_before_it_is_saved(): void
    {
        $guide = $this->guide('Martijn');
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);
        $url = self::URL.'/'.$guide->id;

        $as->patchJson($url, ['body_html' => '<h1>Over mij</h1><p onclick="x()">Op <strong>pad</strong></p><script>alert(1)</script>'])
            ->assertOk()
            ->assertJsonPath('body_html', '<h2>Over mij</h2><p>Op <strong>pad</strong></p>');
        $this->assertSame('body_html', AuditEntry::query()->where('action', 'guide.updated')->sole()->metadata['fields'] ?? null);

        // The same text as the editor sends it again changes nothing; an empty text is ''.
        $as->patchJson($url, ['body_html' => '<h2>Over mij</h2><p>Op <strong>pad</strong></p>'])->assertOk();
        $this->assertSame(1, AuditEntry::query()->where('action', 'guide.updated')->count());
        $as->patchJson($url, ['body_html' => null])->assertOk()->assertJsonPath('body_html', '');

        $as->patchJson($url, ['body_html' => '<p>'.str_repeat('a', 50_000).'</p>'])->assertUnprocessable()
            ->assertJsonPath('errors.body_html.0', 'De tekst is te lang.');
        $as->patchJson($url, ['body_html' => ['<p>a</p>']])->assertUnprocessable()->assertJsonValidationErrors(['body_html']);
    }

    public function test_portrait_and_second_photo_come_from_the_library(): void
    {
        $guide = $this->guide();
        $photo = $this->photo();
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);

        $as->putJson(self::URL.'/'.$guide->id.'/foto/portret', ['media_id' => $photo->id])->assertOk()
            ->assertJsonPath('portrait.id', $photo->id)
            ->assertJsonPath('portrait.title', 'Kampvuur')
            ->assertJsonPath('header', null);
        $as->putJson(self::URL.'/'.$guide->id.'/foto/kopfoto', ['media_id' => $photo->id])->assertOk()
            ->assertJsonPath('header.id', $photo->id);
        $this->assertSame(2, AuditEntry::query()->where('action', 'guide.photo_set')->count());

        $processing = $this->photo('Bezig', MediaStatus::Processing);
        $as->putJson(self::URL.'/'.$guide->id.'/foto/portret', ['media_id' => $processing->id])->assertUnprocessable()
            ->assertJsonValidationErrors(['media_id']);
        $as->putJson(self::URL.'/'.$guide->id.'/foto/portret', ['media_id' => (string) Str::uuid()])->assertUnprocessable();
        $as->putJson(self::URL.'/'.$guide->id.'/foto/portret', [])->assertUnprocessable();

        $as->putJson(self::URL.'/'.$guide->id.'/foto/portret', ['media_id' => null])->assertOk()->assertJsonPath('portrait', null);

        // Deleting the photo from the library empties the second photo.
        $photo->delete();
        $as->getJson(self::URL.'/'.$guide->id)->assertOk()->assertJsonPath('header', null);
    }

    public function test_the_gallery_is_replaced_in_the_given_order(): void
    {
        $guide = $this->guide();
        [$first, $second, $third] = [$this->photo('Een'), $this->photo('Twee'), $this->photo('Drie')];
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);
        $url = self::URL.'/'.$guide->id.'/galerij';

        $as->putJson($url, ['media_ids' => [$third->id, $first->id]])->assertOk();
        $this->assertSame(['Drie', 'Een'], $as->getJson(self::URL.'/'.$guide->id)->collect('gallery')->pluck('title')->all());

        $as->putJson($url, ['media_ids' => [$first->id, $second->id, $third->id]])->assertOk()
            ->assertJsonPath('gallery.1.title', 'Twee');
        // The same list again is no change.
        $as->putJson($url, ['media_ids' => [$first->id, $second->id, $third->id]])->assertOk();
        $this->assertSame(2, AuditEntry::query()->where('action', 'guide.gallery_set')->count());

        $as->putJson($url, ['media_ids' => [$first->id, $first->id]])->assertUnprocessable();
        $as->putJson($url, ['media_ids' => [(string) Str::uuid()]])->assertUnprocessable()->assertJsonValidationErrors(['media_ids']);
        $as->putJson($url, ['media_ids' => array_map(fn () => (string) Str::uuid(), range(1, 41))])->assertUnprocessable()
            ->assertJsonPath('errors.media_ids.0', "Een galerij heeft hooguit 40 foto's.");

        $as->putJson($url, ['media_ids' => []])->assertOk()->assertJsonPath('gallery', []);
        $this->assertDatabaseCount('guide_media', 0);
    }

    public function test_delete_removes_the_guide_and_its_gallery_but_keeps_the_photos(): void
    {
        $guide = $this->guide();
        $photo = $this->photo();
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);
        $as->putJson(self::URL.'/'.$guide->id.'/galerij', ['media_ids' => [$photo->id]])->assertOk();

        $as->deleteJson(self::URL.'/'.$guide->id)->assertNoContent();
        $this->assertDatabaseMissing('guides', ['id' => $guide->id]);
        $this->assertDatabaseCount('guide_media', 0);
        $this->assertDatabaseHas('media', ['id' => $photo->id]);
        $this->assertSame(1, AuditEntry::query()->where('action', 'guide.deleted')->count());
        $as->deleteJson(self::URL.'/'.$guide->id)->assertNotFound();
    }

    public function test_a_save_on_an_older_version_is_refused(): void
    {
        $guide = $this->guide();
        $photo = $this->photo();
        Guide::query()->whereKey($guide->id)->update(['updated_at' => now()->subHour()]);
        $as = $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN);
        $url = self::URL.'/'.$guide->id;
        $seen = $as->getJson($url)->json('updated_at');
        $as->patchJson($url, ['quote' => 'Van een collega', 'seen_updated_at' => $seen])->assertOk();

        $as->patchJson($url, ['quote' => 'Oud', 'seen_updated_at' => $seen])->assertStatus(409)->assertJsonPath('message', Guide::CHANGED_MEANWHILE);
        $as->putJson($url.'/galerij', ['media_ids' => [$photo->id], 'seen_updated_at' => $seen])->assertStatus(409);
        $as->putJson($url.'/foto/portret', ['media_id' => $photo->id, 'seen_updated_at' => $seen])->assertStatus(409);
        $this->assertSame('Van een collega', $guide->refresh()->quote);
    }
}
