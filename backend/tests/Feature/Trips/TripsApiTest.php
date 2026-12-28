<?php

namespace Tests\Feature\Trips;

use App\Domains\Audit\AuditEntry;
use App\Domains\Audit\AuditLabels;
use App\Domains\Guides\Guide;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Media\Media;
use App\Domains\Media\MediaSource;
use App\Domains\Media\MediaStatus;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Trips\CategoryKind;
use App\Domains\Trips\Trip;
use App\Domains\Trips\TripCategory;
use App\Domains\Trips\TripDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Reizen over the API: rights, list with status filter and counts, create with defaults, change with categories and
 * guide, photos, gallery, copy to a new departure, delete, and the effect on guides and categories.
 */
class TripsApiTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private const URL = '/api/reizen';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-12 10:00:00');
    }

    private function office(): User
    {
        return User::factory()->role(Role::Office)->create();
    }

    private function guide(string $name = 'Martijn'): Guide
    {
        $guide = new Guide(['name' => $name, 'slug' => Str::slug($name)]);
        $guide->save();

        return $guide;
    }

    private function photo(string $title = 'Fjord', MediaStatus $status = MediaStatus::Ready): Media
    {
        $media = new Media(['title' => $title]);
        $media->source = MediaSource::Upload;
        $media->status = $status;
        $media->variants = [400 => 'ab/'.Str::random(6).'-400.webp'];
        $media->save();

        return $media;
    }

    private function travelType(string $name = 'Kamperen'): TripCategory
    {
        return TripCategory::create(['name' => $name, 'slug' => Str::slug($name), 'kind' => CategoryKind::Type]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function trip(string $title = 'Noorwegen', string $departure = '2027-07-01', array $values = []): Trip
    {
        $trip = new Trip(['title' => $title, 'slug' => Str::slug($title.' '.$departure), 'departure_date' => $departure] + $values);
        $trip->save();

        return $trip;
    }

    public function test_the_screen_needs_a_session_and_the_right_reizen(): void
    {
        $trip = $this->trip();
        $url = self::URL.'/'.$trip->id;
        $this->withHeaders(self::SPA_ORIGIN)->getJson(self::URL)->assertUnauthorized();
        $this->withHeaders(self::SPA_ORIGIN)->postJson($url.'/kopieren', ['departure_date' => '2028-07-01'])->assertUnauthorized();

        $editor = User::factory()->role(Role::Editor)->create();
        $as = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN);
        $as->getJson(self::URL)->assertForbidden();
        $as->getJson($url)->assertForbidden();
        $as->postJson(self::URL, ['title' => 'x', 'departure_date' => '2027-01-01'])->assertForbidden();
        $as->patchJson($url, ['title' => 'x'])->assertForbidden();
        $as->deleteJson($url)->assertForbidden();
        $as->putJson($url.'/foto/kop', ['media_id' => null])->assertForbidden();
        $as->putJson($url.'/galerij', ['media_ids' => []])->assertForbidden();
        $as->postJson($url.'/kopieren', ['departure_date' => '2028-07-01'])->assertForbidden();
        $this->assertDatabaseCount('trips', 1);
    }

    public function test_an_unknown_or_malformed_id_or_photo_kind_answers_404(): void
    {
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);
        $as->getJson(self::URL.'/'.Str::uuid())->assertNotFound();
        $as->getJson(self::URL.'/12')->assertNotFound();
        $as->putJson(self::URL.'/'.$this->trip()->id.'/foto/galerij', ['media_id' => null])->assertNotFound();
    }

    public function test_the_list_filters_on_status_and_search_and_counts_per_status(): void
    {
        $guide = $this->guide();
        $this->trip('Noorwegen', '2027-07-01', ['published' => true, 'guide_id' => $guide->id, 'trip_code' => 'NO27']);
        $this->trip('Zweden', '2027-03-01');
        $this->trip('IJsland', '2026-08-01', ['published' => true, 'guide_id' => $guide->id]);
        $this->trip('Schotland', '2026-12-12');

        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);
        $response = $as->getJson(self::URL)->assertOk()
            ->assertJsonPath('counts', ['komend' => 3, 'voorbij' => 1, 'concept' => 2, 'alle' => 4])
            ->assertJsonPath('items.0.guide', null);
        $this->assertSame(['Schotland', 'Zweden', 'Noorwegen'], $response->collect('items')->pluck('title')->all());
        $this->assertSame('Martijn', $response->json('items.2.guide.name'));

        $this->assertSame(['IJsland'], $as->getJson(self::URL.'?status=voorbij')->collect('items')->pluck('title')->all());
        $this->assertSame(['Schotland', 'Zweden'], $as->getJson(self::URL.'?status=concept')->collect('items')->pluck('title')->all());
        $this->assertSame(['Noorwegen', 'Zweden', 'Schotland', 'IJsland'], $as->getJson(self::URL.'?status=alle')->collect('items')->pluck('title')->all());
        $this->assertSame(['Noorwegen'], $as->getJson(self::URL.'?status=alle&zoek=no27')->collect('items')->pluck('title')->all());
        $as->getJson(self::URL.'?status=iets&zoek=%25')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_a_new_trip_starts_offline_with_the_default_capacity_and_a_slug_from_the_title(): void
    {
        $office = $this->office();
        $type = $this->travelType();
        $response = $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, [
            'title' => ' Noorwegen per kano ', 'departure_date' => '2027-07-01', 'price_cents' => 129500,
            'category_ids' => [$type->id], 'trip_code' => '',
        ])->assertCreated()
            ->assertJsonPath('slug', 'noorwegen-per-kano')
            ->assertJsonPath('published', false)
            ->assertJsonPath('capacity', 15)
            ->assertJsonPath('price_cents', 129500)
            ->assertJsonPath('trip_code', null)
            ->assertJsonPath('categories.0.name', 'Kamperen');
        $this->assertSame($office->id, AuditEntry::query()->where('action', 'trip.created')->sole()->actor_id);
        $this->assertSame('Reis', app(AuditLabels::class)->subjectLabel(Trip::class));
        $this->assertNotNull(app(SettingsRegistry::class)->field('trip_default_capacity'));

        // An explicit empty capacity stays empty.
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson(self::URL, [
            'title' => 'Zweden', 'departure_date' => '2027-07-01', 'capacity' => null,
        ])->assertCreated()->assertJsonPath('capacity', null);
        $this->assertNotNull($response->json('id'));
    }

    public function test_invalid_input_gets_field_errors(): void
    {
        $this->trip('Noorwegen', '2027-07-01');
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);
        $as->postJson(self::URL, [])->assertUnprocessable()->assertJsonValidationErrors(['title', 'departure_date']);
        $as->postJson(self::URL, ['title' => 'Noorwegen 2027 07 01', 'departure_date' => '1-7-2027', 'price_cents' => -1,
            'capacity' => 20000, 'duration_days' => 0, 'guide_id' => (string) Str::uuid(), 'category_ids' => [(string) Str::uuid()],
            'tagline' => '<script>'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['departure_date', 'price_cents', 'capacity', 'duration_days', 'guide_id', 'category_ids.0', 'tagline'])
            ->assertJsonPath('errors.departure_date.0', 'Vul een geldige vertrekdatum in, met een jaartal van vier cijfers.');
        foreach (['0000-01-01', '0027-07-01', '2100-01-01'] as $date) {
            $as->postJson(self::URL, ['title' => 'Jaartal', 'departure_date' => $date, 'offer_until' => $date])->assertUnprocessable()
                ->assertJsonValidationErrors(['departure_date', 'offer_until']);
        }
        $as->postJson(self::URL, ['title' => 'Noorwegen 2027-07-01', 'departure_date' => '2027-07-01'])->assertUnprocessable()
            ->assertJsonPath('errors.slug.0', 'Dit adres is al in gebruik; vul een ander in.');
        $as->postJson(self::URL, ['title' => 'Online', 'departure_date' => '2027-07-01', 'published' => true])->assertCreated()
            ->assertJsonPath('guide', null)->assertJsonPath('published', true);
    }

    public function test_a_change_saves_fields_guide_and_categories_and_only_a_change_is_audited(): void
    {
        $trip = $this->trip();
        $guide = $this->guide();
        [$type, $country] = [$this->travelType(), TripCategory::query()->where('iso_code', 'NO')->firstOrFail()];
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);

        $as->patchJson(self::URL.'/'.$trip->id, ['guide_id' => $guide->id, 'published' => true, 'category_ids' => [$type->id, $country->id],
            'offer_until' => '2027-03-01', 'summary' => "Regel 1\nRegel 2", 'deposit_cents' => 25000])
            ->assertOk()
            ->assertJsonPath('guide.name', 'Martijn')
            ->assertJsonPath('published', true)
            ->assertJsonPath('offer_until', '2027-03-01')
            ->assertJsonPath('summary', "Regel 1\nRegel 2")
            ->assertJsonCount(2, 'categories');
        $this->assertSame(1, AuditEntry::query()->where('action', 'trip.updated')->count());

        $as->patchJson(self::URL.'/'.$trip->id, ['category_ids' => [$country->id, $type->id], 'deposit_cents' => 25000])->assertOk();
        $this->assertSame(1, AuditEntry::query()->where('action', 'trip.updated')->count());

        // A trip that is online may lose its guide ("reisleider volgt").
        $as->patchJson(self::URL.'/'.$trip->id, ['guide_id' => null])->assertOk()->assertJsonPath('guide', null)->assertJsonPath('published', true);
        $as->patchJson(self::URL.'/'.$trip->id, ['guide_id' => null, 'published' => false, 'category_ids' => []])->assertOk()
            ->assertJsonPath('guide', null)->assertJsonPath('categories', []);
    }

    public function test_the_trip_text_is_cleaned_before_it_is_saved(): void
    {
        $trip = $this->trip();
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);
        $url = self::URL.'/'.$trip->id;

        $as->patchJson($url, ['body_html' => '<p style="color:red">Dag 1</p><iframe src="https://example.com"></iframe><ul><li>Fjord</li></ul>'])
            ->assertOk()
            ->assertJsonPath('body_html', '<p>Dag 1</p><ul><li>Fjord</li></ul>');
        $as->getJson($url)->assertOk()->assertJsonPath('body_html', '<p>Dag 1</p><ul><li>Fjord</li></ul>');

        // A text in characters under the limit but over the byte limit of the sanitiser is refused, never cut.
        $as->patchJson($url, ['body_html' => '<p>'.str_repeat('é', 100_000).'</p>'])->assertUnprocessable()
            ->assertJsonPath('errors.body_html.0', 'De tekst is te lang.');
        $as->getJson($url)->assertOk()->assertJsonPath('body_html', '<p>Dag 1</p><ul><li>Fjord</li></ul>');

        // A new trip may get its text right away.
        $as->postJson(self::URL, ['title' => 'Lapland', 'departure_date' => '2027-02-01', 'body_html' => '<p>Sneeuw</p><p>&nbsp;</p>'])
            ->assertCreated()->assertJsonPath('body_html', '<p>Sneeuw</p>');
    }

    public function test_photos_and_gallery_come_from_the_library(): void
    {
        $trip = $this->trip();
        [$first, $second] = [$this->photo('Een'), $this->photo('Twee')];
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);

        $as->putJson(self::URL.'/'.$trip->id.'/foto/kop', ['media_id' => $first->id])->assertOk()->assertJsonPath('hero.title', 'Een');
        $as->putJson(self::URL.'/'.$trip->id.'/foto/kaart', ['media_id' => $second->id])->assertOk()->assertJsonPath('card.title', 'Twee');
        $as->putJson(self::URL.'/'.$trip->id.'/foto/kop', ['media_id' => $this->photo('Bezig', MediaStatus::Processing)->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['media_id']);

        $as->putJson(self::URL.'/'.$trip->id.'/galerij', ['media_ids' => [$second->id, $first->id]])->assertOk()
            ->assertJsonPath('gallery.0.title', 'Twee');
        $as->putJson(self::URL.'/'.$trip->id.'/galerij', ['media_ids' => [$second->id, $first->id]])->assertOk();
        $this->assertSame(1, AuditEntry::query()->where('action', 'trip.gallery_set')->count());
        $as->putJson(self::URL.'/'.$trip->id.'/galerij', ['media_ids' => [(string) Str::uuid()]])->assertUnprocessable();
        $as->putJson(self::URL.'/'.$trip->id.'/galerij', ['media_ids' => array_map(fn () => (string) Str::uuid(), range(1, 41))])
            ->assertUnprocessable();

        $first->delete();
        $as->getJson(self::URL.'/'.$trip->id)->assertOk()->assertJsonPath('hero', null)->assertJsonCount(1, 'gallery');
    }

    public function test_a_trip_is_copied_to_a_new_departure_offline_with_a_free_address(): void
    {
        $guide = $this->guide();
        $type = $this->travelType();
        $photo = $this->photo();
        $trip = $this->trip('Noorwegen', '2027-07-01', ['published' => true, 'guide_id' => $guide->id, 'fully_booked' => true,
            'price_cents' => 99900, 'capacity' => 12]);
        $trip->categories()->sync([$type->id]);
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);
        $as->putJson(self::URL.'/'.$trip->id.'/galerij', ['media_ids' => [$photo->id]])->assertOk();
        $this->trip('Noorwegen bezet', '2028-01-01', [])->update(['slug' => 'noorwegen-2028']);

        $copy = $as->postJson(self::URL.'/'.$trip->id.'/kopieren', ['departure_date' => '2028-07-01'])->assertCreated()
            ->assertJsonPath('departure_date', '2028-07-01')
            ->assertJsonPath('slug', 'noorwegen-2028-2')
            ->assertJsonPath('published', false)
            ->assertJsonPath('fully_booked', false)
            ->assertJsonPath('price_cents', 99900)
            ->assertJsonPath('capacity', 12)
            ->assertJsonPath('guide.id', $guide->id)
            ->assertJsonPath('categories.0.id', $type->id)
            ->assertJsonPath('gallery.0.id', $photo->id);
        $this->assertNotSame($trip->id, $copy->json('id'));
        $this->assertSame(1, AuditEntry::query()->where('action', 'trip.copied')->count());
        $as->postJson(self::URL.'/'.$trip->id.'/kopieren', ['departure_date' => 'morgen'])->assertUnprocessable();
    }

    public function test_a_copy_leaves_out_what_only_holds_for_the_old_departure(): void
    {
        $trip = $this->trip('Lapland', '2027-02-01', ['price_cents' => 89900, 'old_price_cents' => 99900, 'offer_until' => '2026-12-31',
            'status_label' => 'Nog 2 plaatsen', 'guaranteed' => true]);
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);

        $as->postJson(self::URL.'/'.$trip->id.'/kopieren', ['departure_date' => '2028-02-01'])->assertCreated()
            ->assertJsonPath('price_cents', 99900)
            ->assertJsonPath('old_price_cents', null)
            ->assertJsonPath('offer_until', null)
            ->assertJsonPath('status_label', '')
            ->assertJsonPath('guaranteed', false);
        $as->postJson(self::URL.'/'.$trip->id.'/kopieren', ['departure_date' => '0028-02-01'])->assertUnprocessable()->assertJsonValidationErrors('departure_date');
    }

    public function test_a_save_on_an_older_version_is_refused(): void
    {
        $photo = $this->photo();
        $trip = $this->trip();
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);
        $seen = $as->getJson(self::URL.'/'.$trip->id)->json('updated_at');

        Carbon::setTestNow('2026-12-12 10:05:00');
        $now = $as->patchJson(self::URL.'/'.$trip->id, ['tagline' => 'Van een collega', 'seen_updated_at' => $seen])->assertOk()->json('updated_at');
        $this->assertNotSame($seen, $now);
        $as->patchJson(self::URL.'/'.$trip->id, ['tagline' => 'Oud', 'seen_updated_at' => $seen])->assertStatus(409);
        $as->putJson(self::URL.'/'.$trip->id.'/galerij', ['media_ids' => [$photo->id], 'seen_updated_at' => $seen])->assertStatus(409);
        $as->putJson(self::URL.'/'.$trip->id.'/foto/kop', ['media_id' => $photo->id, 'seen_updated_at' => $seen])->assertStatus(409)
            ->assertJsonPath('message', Trip::CHANGED_MEANWHILE);
        $as->putJson(self::URL.'/'.$trip->id.'/galerij', ['media_ids' => [$photo->id], 'seen_updated_at' => $now])->assertOk()
            ->assertJsonPath('tagline', 'Van een collega')->assertJsonCount(1, 'gallery');
    }

    #[TestWith([-1])]
    #[TestWith([30])]
    public function test_a_copy_of_a_trip_with_a_dated_offer_gets_the_normal_price(int $daysLeft): void
    {
        $trip = $this->trip('Noorwegen', '2027-07-01', ['price_cents' => 100000, 'old_price_cents' => 120000,
            'offer_until' => now('Europe/Amsterdam')->addDays($daysLeft)->toDateString()]);

        $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)
            ->postJson(self::URL.'/'.$trip->id.'/kopieren', ['departure_date' => '2028-07-01'])->assertCreated()
            ->assertJsonPath('price_cents', 120000)->assertJsonPath('old_price_cents', null)->assertJsonPath('offer_until', null);
    }

    public function test_a_copy_without_guide_leaves_out_photos_that_are_no_longer_ready(): void
    {
        $hero = $this->photo('Kop');
        $kept = $this->photo('Blijft');
        $gone = $this->photo('Weg');
        $trip = $this->trip('IJsland', '2027-07-01');
        $trip->forceFill(['hero_media_id' => $hero->id])->save();
        DB::table('trip_gallery')->insert([
            ['trip_id' => $trip->id, 'media_id' => $gone->id, 'position' => 0],
            ['trip_id' => $trip->id, 'media_id' => $kept->id, 'position' => 1],
        ]);
        // Photos that stop being usable between loading and copying (here: back in processing) are left out.
        Media::query()->whereKey([$hero->id, $gone->id])->update(['status' => MediaStatus::Processing->value]);

        $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN)
            ->postJson(self::URL.'/'.$trip->id.'/kopieren', ['departure_date' => '2028-07-01'])->assertCreated()
            ->assertJsonPath('slug', 'ijsland-2028')
            ->assertJsonPath('guide', null)
            ->assertJsonPath('hero', null)
            ->assertJsonCount(1, 'gallery')
            ->assertJsonPath('gallery.0.id', $kept->id);
    }

    public function test_rules_over_more_fields_are_checked_on_the_saved_trip(): void
    {
        $trip = $this->trip('Lapland', '2027-02-01', ['price_cents' => 150000]);
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);

        $as->patchJson(self::URL.'/'.$trip->id, ['deposit_cents' => 150001, 'old_price_cents' => 150000])
            ->assertUnprocessable()->assertJsonValidationErrors(['deposit_cents', 'old_price_cents']);
        $as->patchJson(self::URL.'/'.$trip->id, ['deposit_cents' => 25000, 'old_price_cents' => 175000])->assertOk();
        $as->patchJson(self::URL.'/'.$trip->id, ['price_cents' => 200000])
            ->assertUnprocessable()->assertJsonValidationErrors(['old_price_cents'])->assertJsonMissingValidationErrors(['deposit_cents']);

        $as->patchJson(self::URL.'/'.$trip->id, ['published' => true])
            ->assertOk()->assertJsonPath('published', true)->assertJsonPath('guide', null);
    }

    public function test_delete_removes_the_trip_and_a_used_guide_or_category_cannot_be_deleted(): void
    {
        $guide = $this->guide();
        $type = $this->travelType();
        $other = $this->travelType('Wintersport');
        $trip = $this->trip('Noorwegen', '2027-07-01', ['guide_id' => $guide->id]);
        $trip->categories()->sync([$type->id]);
        $as = $this->actingAs($this->office())->withHeaders(self::SPA_ORIGIN);

        $as->deleteJson('/api/reisleiders/'.$guide->id)->assertUnprocessable()
            ->assertJsonPath('errors.guide.0', 'Deze reisleider heeft nog reizen. Kies bij die reizen eerst een andere reisleider.');
        $as->deleteJson('/api/reistypes-en-landen/'.$type->id)->assertUnprocessable()->assertJsonValidationErrors(['category']);

        // Merging moves the trips to the target.
        $as->postJson('/api/reistypes-en-landen/'.$type->id.'/samenvoegen', ['target_id' => $other->id])->assertOk();
        $this->assertSame([$other->id], DB::table('trip_category_links')->where('trip_id', $trip->id)->pluck('category_id')->all());

        $as->deleteJson(self::URL.'/'.$trip->id)->assertNoContent();
        $this->assertDatabaseMissing('trips', ['id' => $trip->id]);
        $this->assertDatabaseCount('trip_category_links', 0);
        $this->assertSame(1, AuditEntry::query()->where('action', 'trip.deleted')->count());
        $as->deleteJson('/api/reisleiders/'.$guide->id)->assertNoContent();
    }

    public function test_the_trip_directory_gives_chosen_fields_and_the_trips_of_a_guide(): void
    {
        $guide = $this->guide();
        $trip = $this->trip('Noorwegen', '2027-07-01', ['guide_id' => $guide->id, 'trip_code' => 'NO27', 'duration_days' => 10, 'capacity' => 15]);
        $this->trip('Zweden', '2027-03-01');
        $directory = app(TripDirectory::class);

        $summary = $directory->summariesFor([$trip->id, (string) Str::uuid()]);
        $this->assertSame([$trip->id], array_keys($summary));
        $this->assertSame(['id' => $trip->id, 'title' => 'Noorwegen', 'slug' => $trip->slug, 'code' => 'NO27', 'departure_date' => '2027-07-01',
            'duration_days' => 10, 'capacity' => 15, 'fully_booked' => false, 'price_cents' => null, 'deposit_cents' => null,
            'extra_costs_cents' => null, 'guide_id' => $guide->id, 'published' => false], $summary[$trip->id]);
        $this->assertSame([], $directory->summariesFor([]));
        $this->assertSame([$trip->id], $directory->idsGuidedBy($guide->id));
    }
}
