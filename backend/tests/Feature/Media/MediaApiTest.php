<?php

namespace Tests\Feature\Media;

use App\Domains\Audit\AuditEntry;
use App\Domains\Guides\Guide;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Media\ImageProcessor;
use App\Domains\Media\Media;
use App\Domains\Media\MediaSource;
use App\Domains\Media\MediaStatus;
use App\Domains\Media\ProcessUploadJob;
use App\Domains\Trips\SetTripGalleryController;
use App\Domains\Trips\Trip;
use App\Domains\Trips\TripCategory;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/**
 * The photo library over the API: rights, upload with variants, metadata stripped, texts, search and delete.
 */
class MediaApiTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Media::DISK);
        Storage::fake(Media::INCOMING_DISK);
    }

    private function editor(): User
    {
        return User::factory()->role(Role::Editor)->create();
    }

    /**
     * A JPEG of the given size, made with GD.
     *
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    private function jpeg(int $width = 1000, int $height = 700): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, (int) imagecolorallocate($image, 30, 120, 90));
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }

    private function photo(string $title = 'Kampvuur', MediaStatus $status = MediaStatus::Ready): Media
    {
        $media = new Media(['title' => $title, 'alt_text' => 'Tenten bij een meer']);
        $media->source = MediaSource::Upload;
        $media->status = $status;
        $media->variants = [400 => 'ab/foto-400.webp', 800 => 'ab/foto-800.webp'];
        $media->save();
        Storage::disk(Media::DISK)->put('ab/foto-400.webp', 'x');
        Storage::disk(Media::DISK)->put('ab/foto-800.webp', 'x');

        return $media;
    }

    public function test_the_library_needs_a_session_and_the_right_media(): void
    {
        $media = $this->photo();
        $this->withHeaders(self::SPA_ORIGIN)->getJson('/api/media')->assertUnauthorized();

        // Accounting has no right "media".
        $accounting = User::factory()->role(Role::Accounting)->create();
        $this->actingAs($accounting)->withHeaders(self::SPA_ORIGIN)->getJson('/api/media')->assertForbidden();
        $this->actingAs($accounting)->withHeaders(self::SPA_ORIGIN)->getJson('/api/media/'.$media->id)->assertForbidden();
        $this->actingAs($accounting)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/media/'.$media->id, ['title' => 'x'])->assertForbidden();
        $this->actingAs($accounting)->withHeaders(self::SPA_ORIGIN)->deleteJson('/api/media/'.$media->id)->assertForbidden();
        $this->actingAs($accounting)->withHeaders(self::SPA_ORIGIN)
            ->post('/api/media', ['file' => UploadedFile::fake()->createWithContent('a.jpg', $this->jpeg())])->assertForbidden();
        $this->assertSame(1, Media::query()->count());
    }

    public function test_an_upload_becomes_webp_variants_without_metadata_and_is_audited(): void
    {
        $editor = $this->editor();
        $file = UploadedFile::fake()->createWithContent('IMG_1234.jpg', $this->jpeg(1000, 700));

        $response = $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)
            ->post('/api/media', ['file' => $file, 'title' => ' Kampvuur ', 'alt_text' => 'Tenten bij een meer'], ['Accept' => 'application/json'])
            ->assertAccepted()
            ->assertJsonPath('title', 'Kampvuur');

        $id = $response->json('id');
        $this->assertIsString($id);
        $media = Media::query()->findOrFail($id);
        $this->assertSame(MediaStatus::Ready, $media->status);
        $this->assertSame([1000, 700], [$media->width, $media->height]);
        $this->assertSame([400, 800, 1000], array_keys($media->variants));
        $this->assertSame($editor->id, $media->uploaded_by);
        foreach ($media->variants as $path) {
            $bytes = (string) Storage::disk(Media::DISK)->get($path);
            $this->assertSame('RIFF', substr($bytes, 0, 4));
            $this->assertStringNotContainsString('Exif', $bytes);
        }
        $this->assertSame([], Storage::disk(Media::INCOMING_DISK)->allFiles());
        $this->assertSame(1, AuditEntry::query()->where('action', 'media.uploaded')->where('subject_id', $media->id)->count());

        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson('/api/media/'.$media->id)
            ->assertOk()
            ->assertJsonPath('status', 'ready')
            ->assertJsonPath('variants.0.width', 400)
            ->assertJsonMissingPath('uploaded_by')
            ->assertJsonMissingPath('legacy_url');
    }

    public function test_an_upload_waits_for_the_queue_in_status_processing(): void
    {
        Queue::fake();
        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)
            ->post('/api/media', ['file' => UploadedFile::fake()->createWithContent('a.png', $this->jpeg())], ['Accept' => 'application/json'])
            ->assertAccepted()
            ->assertJsonPath('status', 'processing')
            ->assertJsonPath('thumbnail_url', null)
            ->assertJsonPath('title', '')
            ->assertJsonPath('alt_text', '');

        Queue::assertPushed(ProcessUploadJob::class);
        $this->assertCount(1, Storage::disk(Media::INCOMING_DISK)->allFiles());
    }

    public function test_files_that_are_no_photo_are_refused(): void
    {
        $editor = $this->editor();
        $send = fn (UploadedFile $file) => $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)
            ->post('/api/media', ['file' => $file], ['Accept' => 'application/json']);

        $send(UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo 1;'))
            ->assertUnprocessable()->assertJsonPath('errors.file', ['Kies een JPEG-, PNG- of WebP-foto.']);
        $send(UploadedFile::fake()->create('groot.jpg', 16 * 1024, 'image/jpeg'))
            ->assertUnprocessable()->assertJsonValidationErrors(['file']);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->post('/api/media', [], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['file']);

        $this->assertSame(0, Media::query()->count());
    }

    public function test_a_photo_of_an_unusable_size_is_refused_with_the_reason(): void
    {
        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)
            ->post('/api/media', ['file' => UploadedFile::fake()->createWithContent('klein.jpg', $this->jpeg(150, 1000))], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('errors.file.0', 'De foto is te klein: de kortste zijde moet minstens 200 pixels zijn.');
        $this->assertSame(0, Media::query()->count());

        $this->assertNull(ImageProcessor::sizeProblem(8000, 5000));
        $this->assertStringContainsString('maximaal 40 megapixel', (string) ImageProcessor::sizeProblem(8000, 6000));
    }

    public function test_a_broken_photo_ends_as_failed_and_stays_in_the_list_with_the_reason(): void
    {
        $editor = $this->editor();
        // The header is right, the picture behind it is not: only the queue finds out.
        $png = substr((string) hex2bin('89504e470d0a1a0a0000000d49484452'), 0, 16).pack('NN', 600, 400)."\x08\x02\x00\x00\x00".str_repeat('x', 200);
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)
            ->post('/api/media', ['file' => UploadedFile::fake()->createWithContent('kapot.png', $png)], ['Accept' => 'application/json'])
            ->assertAccepted();

        $media = Media::query()->sole();
        $this->assertSame(MediaStatus::Failed, $media->status);
        $this->assertSame([], Storage::disk(Media::INCOMING_DISK)->allFiles());
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson('/api/media')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.status', 'failed')->assertJsonPath('items.0.failure_reason', 'De foto kan niet worden gelezen.');
        // The photo picker asks for usable photos only.
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson('/api/media?klaar=1')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_photos_are_found_by_country(): void
    {
        $photo = $this->photo('Kamp');
        $this->photo('Elders');
        $norway = TripCategory::query()->where('iso_code', 'NO')->sole();
        $photo->countries()->attach($norway->id);

        $as = $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN);
        $as->getJson('/api/media?land='.$norway->id)->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $photo->id);
        $as->getJson('/api/media?zoek=noorw')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $photo->id);
        $as->getJson('/api/media?land=onzin')->assertUnprocessable();
    }

    public function test_a_search_with_broken_text_is_refused_not_a_500(): void
    {
        $as = $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN);
        foreach (['%FF', 'a%00b'] as $broken) {
            $as->getJson('/api/media?zoek='.$broken)->assertUnprocessable();
            $this->getJson('/api/public/reizen?zoek='.$broken)->assertUnprocessable();
            $this->getJson('/api/public/zoeken?q=ab'.$broken)->assertUnprocessable();
        }
        $this->getJson('/api/public/reizen?zoek=Itali%C3%AB')->assertOk();
    }

    public function test_a_photo_in_use_is_not_deleted_and_the_places_are_named(): void
    {
        $media = $this->photo();
        $trip = new Trip(['title' => 'IJsland', 'slug' => 'ijsland', 'departure_date' => '2027-07-10']);
        $trip->hero_media_id = $media->id;
        $trip->save();
        $guide = new Guide(['name' => 'Martijn', 'slug' => 'martijn']);
        $guide->save();
        DB::table('guide_media')->insert(['guide_id' => $guide->id, 'media_id' => $media->id, 'position' => 0]);
        TripCategory::query()->where('iso_code', 'NO')->update(['image_media_id' => $media->id]);
        DB::table('list_headers')->where('key', 'faq')->update(['image_media_id' => $media->id]);
        $category = (string) Str::uuid();
        DB::table('faq_categories')->insert(['id' => $category, 'name' => 'Proef', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('faqs')->insert(['id' => (string) Str::uuid(), 'category_id' => $category, 'slug' => 'wat-mee', 'question' => 'Wat neem ik mee?', 'created_at' => now(), 'updated_at' => now(),
            'answer_html' => '<img src="/api-media/ab/'.$media->id.'-400.webp">']);
        $page = ['id' => (string) Str::uuid(), 'path' => '/over/', 'title' => 'Over ons', 'created_at' => now(), 'updated_at' => now()];
        DB::table('pages')->insert($page + ['blocks' => json_encode([['type' => 'foto', 'data' => ['photo' => $media->id]]])]);
        DB::table('posts')->insert(['id' => (string) Str::uuid(), 'slug' => 'verslag', 'title' => 'Verslag', 'created_at' => now(), 'updated_at' => now(),
            'draft' => json_encode(['image_media_id' => $media->id])]);

        $as = $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN);
        $as->deleteJson('/api/media/'.$media->id)->assertStatus(409)->assertJsonPath('message',
            'Deze foto is nog in gebruik: reis "IJsland" (10-07-2027), reisleider Martijn, land Noorwegen, pagina "Over ons", blogbericht "Verslag"'
            .' en nog 2 andere plekken. Kies daar eerst een andere foto.');
        $this->assertSame($media->id, $trip->refresh()->hero_media_id);
        Storage::disk(Media::DISK)->assertExists('ab/foto-400.webp');
        $this->assertSame(0, AuditEntry::query()->where('action', 'media.deleted')->count());
    }

    public function test_imported_text_counts_only_while_the_site_shows_it(): void
    {
        $media = $this->photo();
        $page = (string) Str::uuid();
        DB::table('pages')->insert(['id' => $page, 'path' => '/over/', 'title' => 'Over ons', 'created_at' => now(), 'updated_at' => now(),
            'body_html' => '<img src="/api-media/ab/'.$media->id.'-400.webp">']);

        $as = $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN);
        $as->deleteJson('/api/media/'.$media->id)->assertStatus(409);
        DB::table('pages')->where('id', $page)->update(['managed_in_crm' => true, 'blocks' => json_encode([['type' => 'tekst', 'data' => ['html' => '<p>Nieuw</p>']]])]);
        $as->deleteJson('/api/media/'.$media->id)->assertNoContent();
    }

    public function test_a_whole_gallery_can_be_uploaded_within_a_minute(): void
    {
        $as = $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN);
        for ($number = 0; $number < SetTripGalleryController::MAX_PHOTOS; $number++) {
            $as->post('/api/media', [], ['Accept' => 'application/json'])->assertUnprocessable();
        }
    }

    public function test_the_list_is_newest_first_and_searches_title_and_description(): void
    {
        $this->photo('Kampvuur');
        $this->travel(1)->minutes();
        $this->photo('Bergwandeling');

        $editor = $this->editor();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson('/api/media')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('items.0.title', 'Bergwandeling')
            ->assertJsonPath('items.0.thumbnail_url', Storage::disk(Media::DISK)->url('ab/foto-400.webp'));

        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson('/api/media?zoek=kamp')
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.title', 'Kampvuur');
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson('/api/media?zoek=%25')
            ->assertOk()->assertJsonPath('total', 0);
    }

    public function test_texts_can_be_changed_and_only_a_change_is_audited(): void
    {
        $media = $this->photo();
        $editor = $this->editor();

        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/media/'.$media->id, ['caption' => ' Avond aan het meer ', 'photographer' => null])
            ->assertOk()
            ->assertJsonPath('caption', 'Avond aan het meer')
            ->assertJsonPath('title', 'Kampvuur');
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/media/'.$media->id, ['caption' => 'Avond aan het meer'])->assertOk();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/media/'.$media->id, ['title' => "Regel\neen"])->assertUnprocessable()->assertJsonValidationErrors(['title']);

        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/media/'.$media->id, ['title' => '   '])->assertOk()->assertJsonPath('title', '');
        $this->assertSame('', $media->refresh()->title);

        $entries = AuditEntry::query()->where('action', 'media.updated')->orderBy('id')->get();
        $this->assertCount(2, $entries);
        $this->assertEquals(['fields' => 'caption'], $entries->first()?->metadata);
        $this->assertEquals(['fields' => 'title'], $entries->last()?->metadata);
    }

    public function test_delete_removes_the_row_and_the_files(): void
    {
        $media = $this->photo();
        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)->deleteJson('/api/media/'.$media->id)->assertNoContent();

        $this->assertSame(0, Media::query()->count());
        $this->assertSame(1, AuditEntry::query()->where('action', 'media.deleted')->where('subject_id', $media->id)->count());
        Storage::disk(Media::DISK)->assertMissing('ab/foto-400.webp');
        Storage::disk(Media::DISK)->assertMissing('ab/foto-800.webp');
    }

    public function test_an_upload_whose_job_cannot_be_queued_ends_as_failed(): void
    {
        Queue::shouldReceive('connection')->andThrow(new \RuntimeException('queue down'));

        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)
            ->post('/api/media', ['file' => UploadedFile::fake()->createWithContent('a.jpg', $this->jpeg())], ['Accept' => 'application/json'])
            ->assertServerError();

        $this->assertSame(MediaStatus::Failed, Media::query()->sole()->status);
        $this->assertStringContainsString('Upload de foto opnieuw', Media::query()->sole()->failure_reason);
        $this->assertSame([], Storage::disk(Media::INCOMING_DISK)->allFiles());
    }

    public function test_an_upload_that_cannot_be_stored_leaves_no_row_and_no_job(): void
    {
        Queue::fake();
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('putFileAs')->once()->andReturn(false);
        $disk->shouldReceive('delete')->once()->andReturn(true);
        Storage::set(Media::INCOMING_DISK, $disk);

        $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)
            ->post('/api/media', ['file' => UploadedFile::fake()->createWithContent('a.jpg', $this->jpeg())], ['Accept' => 'application/json'])
            ->assertServerError();

        $this->assertSame(0, Media::query()->count());
        $this->assertSame(0, AuditEntry::query()->where('action', 'media.uploaded')->count());
        Queue::assertNothingPushed();
    }

    public function test_an_unknown_or_malformed_id_answers_404(): void
    {
        $editor = $this->editor();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson('/api/media/0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11')->assertNotFound();
        $this->actingAs($editor)->withHeaders(self::SPA_ORIGIN)->getJson('/api/media/123')->assertNotFound();
    }

    public function test_the_job_ignores_a_photo_that_is_gone_or_already_processed(): void
    {
        Storage::disk(Media::INCOMING_DISK)->put('weg', $this->jpeg());
        (new ProcessUploadJob('0b5e8f1c-3c3a-4f7e-9a51-2c9d6f0e4b11', 'weg'))->handle(app(ImageProcessor::class));
        $this->assertSame([], Storage::disk(Media::INCOMING_DISK)->allFiles());

        $media = $this->photo();
        $job = new ProcessUploadJob($media->id, 'ontbreekt');
        $job->handle(app(ImageProcessor::class));
        $job->failed(null);
        $this->assertSame(MediaStatus::Ready, $media->refresh()->status);

        $processing = $this->photo('Bezig', MediaStatus::Processing);
        (new ProcessUploadJob($processing->id, 'ontbreekt'))->failed(new \RuntimeException('kapot'));
        $this->assertSame(MediaStatus::Failed, $processing->refresh()->status);
    }

    public function test_a_photo_whose_upload_is_missing_ends_as_failed_without_a_retry(): void
    {
        $processing = $this->photo('Na herstel', MediaStatus::Processing);
        $job = new ProcessUploadJob($processing->id, 'na-herstel-weg');
        $job->handle(app(ImageProcessor::class));

        $this->assertSame(MediaStatus::Failed, $processing->refresh()->status);
    }

    public function test_the_countries_for_a_photo_are_listed_for_the_right_media_only(): void
    {
        $this->withHeaders(self::SPA_ORIGIN)->getJson('/api/media/landen')->assertUnauthorized();
        $accounting = User::factory()->role(Role::Accounting)->create();
        $this->actingAs($accounting)->withHeaders(self::SPA_ORIGIN)->getJson('/api/media/landen')->assertForbidden();

        // An editor has "media" but not "reizen", and still gets the countries: only id and name, sorted by name.
        $items = $this->actingAs($this->editor())->withHeaders(self::SPA_ORIGIN)->getJson('/api/media/landen')
            ->assertOk()->collect('items');
        $this->assertCount(250, $items);
        $first = $items->first();
        $this->assertIsArray($first);
        $this->assertSame(['id', 'name'], array_keys($first));
        // Sorted by the database collation, as the other lists are.
        $names = $items->pluck('name')->all();
        $expected = DB::table('trip_categories')->where('kind', 'bestemming')->orderBy('name')->pluck('name')->all();
        $this->assertSame($expected, $names);
        $this->assertContains('Nederland', $names);
    }
}
