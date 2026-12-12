<?php

namespace Tests\Feature\Import;

use App\Domains\Import\ImportReport;
use App\Domains\Import\PhotoImporter;
use App\Domains\Import\WordPressSite;
use App\Domains\Media\Media;
use App\Domains\Media\MediaSource;
use App\Domains\Media\MediaStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeWordPressSite;
use Tests\TestCase;

/** A photo that cannot be processed leaves nothing behind, so the next run tries it again. */
class PhotoImporterTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_rejected_photo_leaves_no_row_and_no_file(): void
    {
        Storage::fake(Media::DISK);
        Storage::fake(Media::INCOMING_DISK);
        Http::fake(['https://www.example.test/*' => Http::response('geen afbeelding', 200, ['Content-Type' => 'image/jpeg'])]);
        $report = new ImportReport;
        $importer = new PhotoImporter(new WordPressSite('https://www.example.test', '', 0), $report, false);

        $this->assertNull($importer->id('https://www.example.test/app/uploads/2020/kapot.jpg'));
        $this->assertSame(0, Media::query()->count());
        $this->assertSame([], Storage::disk(Media::INCOMING_DISK)->allFiles());
    }

    #[DataProvider('staleStatuses')]
    public function test_a_row_left_in_processing_or_failed_is_downloaded_again(MediaStatus $status): void
    {
        Storage::fake(Media::DISK);
        Storage::fake(Media::INCOMING_DISK);
        $url = 'https://www.example.test/app/uploads/2020/oud.jpg';
        Http::fake([$url => Http::response(FakeWordPressSite::jpeg(), 200, ['Content-Type' => 'image/jpeg'])]);
        $stale = new Media(['title' => 'oud', 'alt_text' => '']);
        $stale->id = (string) Str::uuid7();
        $stale->source = MediaSource::Import;
        $stale->status = $status;
        $stale->legacy_url = $url;
        $stale->save();
        $importer = new PhotoImporter(new WordPressSite('https://www.example.test', '', 0), new ImportReport, false);

        $id = $importer->id($url);

        $this->assertNotNull($id);
        $this->assertNotSame($stale->id, $id);
        $this->assertSame(1, Media::query()->count());
    }

    /**
     * @return array<string, array{MediaStatus}>
     */
    public static function staleStatuses(): array
    {
        return ['processing' => [MediaStatus::Processing], 'failed' => [MediaStatus::Failed]];
    }
}
