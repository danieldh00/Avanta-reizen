<?php

namespace Tests\Feature\Trips;

use App\Domains\Audit\AuditEntry;
use App\Domains\Audit\AuditLabels;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Media\Media;
use App\Domains\Media\MediaSource;
use App\Domains\Media\MediaStatus;
use App\Domains\Trips\CategoryKind;
use App\Domains\Trips\TripCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Reistypes en landen over the API: rights, the seeded countries, create, change, photo, merge, delete, and the
 * countries on a photo in the photo library.
 */
class TripCategoriesApiTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private const URL = '/api/reistypes-en-landen';

    private function office(): User
    {
        return User::factory()->role(Role::Office)->create();
    }

    private function photo(MediaStatus $status = MediaStatus::Ready): Media
    {
        $media = new Media(['title' => 'Woestijn']);
        $media->source = MediaSource::Upload;
        $media->status = $status;
        $media->variants = [400 => 'ab/foto-400.webp'];
        $media->save();

        return $media;
    }

    private function country(string $isoCode): TripCategory
    {
        return TripCategory::query()->where('iso_code', $isoCode)->firstOrFail();
    }

    private function travelType(string $name = 'Kamperen'): TripCategory
    {
        return TripCategory::create(['name' => $name, 'slug' => Str::slug($name), 'kind' => CategoryKind::Type]);
    }

    public function test_the_screen_needs_a_session_and_the_right_reizen(): void
    {
        $category = $this->travelType();
        $this->withHeaders(self::SPA_ORIGIN)->getJson(self::URL)->assertUnauthorized();

        // The editor has media and content, but not "reizen".
        $editor = User::factory()->role(Role::Editor)->create();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson(self::URL)->assertForbidden();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'/'.$category->id)->assertForbidden();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, ['name' => 'x', 'kind' => 'type'])->assertForbidden();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson(self::URL.'/'.$category->id, ['name' => 'x'])->assertForbidden();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->deleteJson(self::URL.'/'.$category->id)->assertForbidden();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->putJson(self::URL.'/'.$category->id.'/foto', ['media_id' => null])->assertForbidden();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL.'/'.$category->id.'/samenvoegen', ['target_id' => $category->id])->assertForbidden();
        $this->assertDatabaseHas('trip_categories', ['id' => $category->id, 'name' => 'Kamperen']);
    }

    public function test_photo_and_merge_need_a_session(): void
    {
        $category = $this->travelType();
        $this->withHeaders(self::SPA_ORIGIN)->putJson(self::URL.'/'.$category->id.'/foto', ['media_id' => null])->assertUnauthorized();
        $this->withHeaders(self::SPA_ORIGIN)->postJson(self::URL.'/'.$category->id.'/samenvoegen', ['target_id' => $category->id])->assertUnauthorized();
    }

    public function test_all_countries_of_the_world_are_seeded_and_can_be_filtered(): void
    {
        $this->travelType();
        $office = $this->office();

        $countries = $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'?soort=bestemming')->assertOk()->collect('items');
        $this->assertCount(250, $countries);
        $this->assertContains('NL', $countries->pluck('iso_code'));

        $types = $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'?soort=type')->assertOk()->collect('items');
        $this->assertSame(['Kamperen'], $types->pluck('name')->all());

        $found = $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'?zoek=nl')->assertOk()->collect('items');
        $this->assertContains('Nederland', $found->pluck('name'));

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'?soort=onbekend')->assertUnprocessable()->assertJsonValidationErrors('soort');
    }

    public function test_a_category_is_created_with_a_slug_from_its_name_and_audited(): void
    {
        $office = $this->office();
        $response = $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, [
            'name' => '  Verre reizen ', 'kind' => 'type', 'icon' => 'verre-reizen', 'intro' => 'Ver weg', 'sort_order' => 3,
            'body_html' => '<p>Ver <em>weg</em></p><img src="javascript:x">',
        ])->assertCreated();

        $response->assertJsonPath('slug', 'verre-reizen')->assertJsonPath('name', 'Verre reizen')
            ->assertJsonPath('icon', 'verre-reizen')->assertJsonPath('photo_count', 0)->assertJsonPath('image', null)
            ->assertJsonPath('body_html', '<p>Ver <em>weg</em></p>');
        $this->assertTrue(AuditEntry::query()->where('action', 'trip_category.created')->exists());

        // The same name again: the derived slug is taken.
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, ['name' => 'Verre reizen', 'kind' => 'type'])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
        // A name without letters or digits gives no slug.
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, ['name' => '!!!', 'kind' => 'type'])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
    }

    public function test_invalid_input_gets_field_errors(): void
    {
        $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, [
            'kind' => 'land', 'slug' => 'Met Spaties', 'icon' => 'raket', 'sort_order' => 10_000,
            'body_html' => str_repeat('a', 100_001),
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'kind', 'slug', 'icon', 'sort_order', 'body_html']);
    }

    public function test_a_change_saves_only_what_changed(): void
    {
        $category = $this->travelType();
        $office = $this->office();

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->patchJson(self::URL.'/'.$category->id, ['show_on_home' => true, 'slug' => 'kamperen-in-europa'])
            ->assertOk()->assertJsonPath('show_on_home', true)->assertJsonPath('slug', 'kamperen-in-europa')->assertJsonPath('name', 'Kamperen');
        $this->assertSame(1, AuditEntry::query()->where('action', 'trip_category.updated')->count());

        // Nothing changes: no audit entry.
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->patchJson(self::URL.'/'.$category->id, ['show_on_home' => true])->assertOk();
        $this->assertSame(1, AuditEntry::query()->where('action', 'trip_category.updated')->count());

        // An emptied slug is made from the (current) name again.
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->patchJson(self::URL.'/'.$category->id, ['slug' => ''])
            ->assertOk()->assertJsonPath('slug', 'kamperen');
    }

    public function test_a_slug_in_use_by_another_category_is_refused(): void
    {
        $category = $this->travelType();
        $office = $this->office();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->patchJson(self::URL.'/'.$category->id, ['slug' => 'nederland'])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->patchJson(self::URL.'/'.$category->id, ['name' => 'Nederland', 'slug' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
        // Its own slug is fine.
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->patchJson(self::URL.'/'.$category->id, ['slug' => 'kamperen'])->assertOk();
    }

    public function test_a_country_with_photos_keeps_its_kind(): void
    {
        $country = $this->country('JO');
        $country->photos()->attach($this->photo()->id);

        $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)->patchJson(self::URL.'/'.$country->id, ['kind' => 'overig'])
            ->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->assertSame(CategoryKind::Destination, $country->refresh()->kind);
    }

    public function test_a_ready_photo_can_be_set_and_removed(): void
    {
        $category = $this->travelType();
        $photo = $this->photo();
        $office = $this->office();
        $url = self::URL.'/'.$category->id.'/foto';

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->putJson($url, ['media_id' => $photo->id])
            ->assertOk()->assertJsonPath('image.id', $photo->id)->assertJsonPath('image.title', 'Woestijn');
        $this->assertTrue(AuditEntry::query()->where('action', 'trip_category.image_set')->exists());

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->putJson($url, ['media_id' => null])->assertOk()->assertJsonPath('image', null);

        $processing = $this->photo(MediaStatus::Processing);
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->putJson($url, ['media_id' => $processing->id])
            ->assertUnprocessable()->assertJsonValidationErrors('media_id');
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->putJson($url, ['media_id' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('media_id');
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->putJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('media_id');
    }

    public function test_a_deleted_photo_empties_the_category_photo(): void
    {
        $category = $this->travelType();
        $photo = $this->photo();
        $category->image_media_id = $photo->id;
        $category->save();

        $photo->delete();
        $this->assertNull($category->refresh()->image_media_id);
    }

    public function test_merge_moves_the_photos_and_deletes_the_duplicate(): void
    {
        $target = $this->country('SA');
        $duplicate = TripCategory::create(['name' => 'Saudi-Arabië', 'slug' => 'saudi-arabie-2', 'kind' => CategoryKind::Destination]);
        $shared = $this->photo();
        $only = $this->photo();
        $target->photos()->attach($shared->id);
        $duplicate->photos()->attach([$shared->id, $only->id]);

        $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)
            ->postJson(self::URL.'/'.$duplicate->id.'/samenvoegen', ['target_id' => $target->id])
            ->assertOk()->assertJsonPath('id', $target->id)->assertJsonPath('photo_count', 2);

        $this->assertDatabaseMissing('trip_categories', ['id' => $duplicate->id]);
        $this->assertSame(1, AuditEntry::query()->where('action', 'trip_category.merged')->count());
    }

    public function test_merge_is_refused_with_itself_another_kind_or_a_missing_target(): void
    {
        $country = $this->country('JO');
        $office = $this->office();
        $url = self::URL.'/'.$country->id.'/samenvoegen';

        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson($url, ['target_id' => $country->id])
            ->assertUnprocessable()->assertJsonValidationErrors('target_id');
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson($url, ['target_id' => $this->travelType()->id])
            ->assertUnprocessable()->assertJsonValidationErrors('target_id');
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson($url, ['target_id' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('target_id');
        $this->assertDatabaseHas('trip_categories', ['id' => $country->id]);
    }

    public function test_delete_removes_an_unused_category_and_refuses_one_with_photos(): void
    {
        $office = $this->office();
        $unused = $this->travelType();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->deleteJson(self::URL.'/'.$unused->id)->assertNoContent();
        $this->assertDatabaseMissing('trip_categories', ['id' => $unused->id]);
        $this->assertSame(1, AuditEntry::query()->where('action', 'trip_category.deleted')->count());

        $country = $this->country('JO');
        $country->photos()->attach($this->photo()->id);
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->deleteJson(self::URL.'/'.$country->id)
            ->assertUnprocessable()->assertJsonValidationErrors('category');
        $this->assertDatabaseHas('trip_categories', ['id' => $country->id]);
    }

    public function test_an_unknown_or_malformed_id_answers_404(): void
    {
        $office = $this->office();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'/'.Str::uuid())->assertNotFound();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'/123')->assertNotFound();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->patchJson(self::URL.'/'.Str::uuid(), ['name' => 'x'])->assertNotFound();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->deleteJson(self::URL.'/'.Str::uuid())->assertNotFound();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->putJson(self::URL.'/'.Str::uuid().'/foto', ['media_id' => null])->assertNotFound();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->putJson(self::URL.'/123/foto', ['media_id' => null])->assertNotFound();
        $target = $this->travelType()->id;
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL.'/'.Str::uuid().'/samenvoegen', ['target_id' => $target])->assertNotFound();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL.'/123/samenvoegen', ['target_id' => $target])->assertNotFound();
    }

    public function test_a_slug_taken_at_the_same_time_gets_a_field_error_not_a_500(): void
    {
        // Simulates another request that saves the same slug between the validation and the insert or update.
        $sneakIn = function (TripCategory $category): void {
            DB::table('trip_categories')->insert(['id' => (string) Str::uuid7(), 'slug' => $category->slug, 'name' => 'Tegelijk',
                'kind' => 'type', 'created_at' => now(), 'updated_at' => now()]);
        };
        $office = $this->office();
        $existing = $this->travelType();

        TripCategory::creating($sneakIn);
        TripCategory::updating($sneakIn);
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, ['name' => 'Wintersport', 'kind' => 'type'])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->patchJson(self::URL.'/'.$existing->id, ['slug' => 'zomersport'])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->assertSame('kamperen', $existing->refresh()->slug);
    }

    public function test_a_country_that_changes_kind_at_the_same_time_is_not_linked(): void
    {
        $photo = $this->photo();
        $country = $this->country('JO');
        // Simulates another request that makes the country "overig" between the validation and the link.
        Media::saving(function () use ($country): void {
            DB::table('trip_categories')->where('id', $country->id)->update(['kind' => 'overig']);
        });

        $this->actingAs(User::factory()->role(Role::Editor)->create())->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/media/'.$photo->id, ['title' => 'Petra', 'country_ids' => [$country->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('country_ids');
        $this->assertDatabaseMissing('media_countries', ['media_id' => $photo->id]);
        $this->assertSame('Woestijn', $photo->refresh()->title);
    }

    public function test_a_photo_gets_its_countries_in_the_photo_library(): void
    {
        $photo = $this->photo();
        $jordan = $this->country('JO');
        $egypt = $this->country('EG');
        $editor = User::factory()->role(Role::Editor)->create();
        $url = '/api/media/'.$photo->id;

        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson($url, ['country_ids' => [$jordan->id, $egypt->id]])
            ->assertOk()->assertJsonPath('countries.0.name', 'Egypte')->assertJsonPath('countries.1.name', 'Jordanië');
        $this->assertSame(['fields' => 'countries'], AuditEntry::query()->where('action', 'media.updated')->sole()->metadata);

        // Texts only: the countries stay.
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson($url, ['title' => 'Petra'])->assertOk()->assertJsonCount(2, 'countries');

        // A travel type is no country; an unknown id neither.
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson($url, ['country_ids' => [$this->travelType()->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('country_ids.0');
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson($url, ['country_ids' => [(string) Str::uuid()]])
            ->assertUnprocessable()->assertJsonValidationErrors('country_ids.0');

        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->patchJson($url, ['country_ids' => []])->assertOk()->assertJsonCount(0, 'countries');
        $this->assertDatabaseMissing('media_countries', ['media_id' => $photo->id]);
    }

    public function test_the_audit_log_names_the_actions_in_dutch(): void
    {
        $labels = $this->app->make(AuditLabels::class);
        $this->assertSame('Reistypes of landen samengevoegd', $labels->action('trip_category.merged'));
        $this->assertSame('Reistype of land', $labels->subjectLabel((new TripCategory)->getMorphClass()));
    }

    public function test_a_deleted_category_sends_visitors_to_the_trips(): void
    {
        $category = $this->travelType();

        $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)->deleteJson(self::URL.'/'.$category->id)->assertNoContent();
        $this->assertDatabaseHas('redirects', ['from_path' => '/reis-categorie/'.$category->slug.'/', 'to_url' => '/reis/']);
    }

    public function test_a_slug_made_from_a_long_name_fits(): void
    {
        $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)
            ->postJson(self::URL, ['name' => trim(str_repeat('wandelen ', 12)), 'kind' => 'type'])->assertCreated()
            ->assertJsonPath('slug', fn (string $slug): bool => strlen($slug) <= 80 && ! str_ends_with($slug, '-'));
    }
}
