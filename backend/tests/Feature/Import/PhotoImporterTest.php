<?php

namespace Tests\Feature\Import;

use App\Domains\Import\ImportReport;
use App\Domains\Import\PhotoImporter;
use App\Domains\Import\WordPressSite;
use App\Domains\Media\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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
}
