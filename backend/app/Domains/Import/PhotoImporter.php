<?php

namespace App\Domains\Import;

use App\Domains\Media\Media;
use App\Domains\Media\MediaSource;
use App\Domains\Media\MediaStatus;
use App\Domains\Media\ProcessUploadJob;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Brings the photos of the old site into the photo library: a photo already imported (same legacy_url) is reused, a
 * new one is downloaded and gets its WebP variants right away (the upload job, run in this process). In a dry run
 * nothing is downloaded; the photos are only counted. With --without-photos new photos are skipped.
 */
class PhotoImporter
{
    /** @var array<string, string|null> media id (or null) per address, for this run */
    private array $seen = [];

    /** Photos of the old site this run could not hand over (failed, or skipped by --without-photos). */
    private int $missing = 0;

    /**
     * @param  bool  $skipNew  only reuse photos imported before; download nothing (--without-photos)
     */
    public function __construct(
        private readonly WordPressSite $site,
        private readonly ImportReport $report,
        private readonly bool $dryRun,
        private readonly bool $skipNew = false,
    ) {}

    /** Whether this run downloads new photos (not a dry run and not --without-photos). */
    public function downloads(): bool
    {
        return ! $this->dryRun && ! $this->skipNew;
    }

    /**
     * The library id for a photo of the old site, or null (no photo of the site, not usable, or a dry run).
     */
    public function id(?string $url, string $alt = ''): ?string
    {
        $url = $this->absolute($url);

        if ($url === null) {
            return null;
        }
        $id = $this->byUrl($url, $alt, false);
        if ($id === null) {
            $this->missing++;
        }

        return $id;
    }

    /** How many photos are missing so far; a caller compares before and after to know whether its photos all came. */
    public function missing(): int
    {
        return $this->missing;
    }

    /**
     * The library id of the still image of a YouTube video (for a video slide without a photo), or null.
     */
    public function poster(string $videoId): ?string
    {
        $urls = $this->site->posterUrls($videoId);
        foreach ($urls as $position => $url) {
            $id = $this->byUrl($url, '', $position < count($urls) - 1);
            if ($id !== null) {
                return $id;
            }
        }

        return null;
    }

    /** @param  bool  $quiet  no warning when the download fails (another address is tried next) */
    private function byUrl(string $url, string $alt, bool $quiet): ?string
    {
        if (array_key_exists($url, $this->seen)) {
            return $this->seen[$url];
        }
        $existing = Media::query()->where('legacy_url', $url)->first(['id', 'status']);
        if ($existing !== null && $existing->status !== MediaStatus::Ready && ! $this->dryRun && ! $this->skipNew) {
            // Left behind by an interrupted run (still processing, or failed): start this photo over. Real runs are
            // serialised by a lock in the command, so this is never another run's work in progress.
            Media::query()->whereKey($existing->id)->delete();
            Storage::disk(Media::INCOMING_DISK)->delete($existing->id);
            $existing = null;
        }
        if ($existing !== null) {
            $this->report->count('foto', 'bestaat al');

            return $this->seen[$url] = $existing->status === MediaStatus::Ready ? $existing->id : null;
        }
        if ($this->dryRun || $this->skipNew) {
            $this->report->count('foto', $this->dryRun ? 'nieuw' : 'overgeslagen');

            return $this->seen[$url] = null;
        }

        return $this->seen[$url] = $this->download($url, $alt, $quiet);
    }

    /**
     * The address of a photo for use inside imported HTML (the largest variant up to 1600 px), or null.
     */
    public function inlineUrl(?string $url, string $alt = ''): ?string
    {
        $id = $this->id($url, $alt);
        $media = $id === null ? null : Media::query()->find($id, ['id', 'variants']);
        if ($media === null) {
            return null;
        }
        $chosen = null;
        foreach ($media->variantUrls() as $width => $variantUrl) {
            if ($chosen === null || $width <= 1600) {
                $chosen = $variantUrl;
            }
        }

        return $chosen;
    }

    /** The absolute address of a photo in the uploads of the site, or null for anything else. */
    private function absolute(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            $url = $this->site->url($url);
        }

        return $this->site->owns($url) && str_starts_with((string) parse_url($url, PHP_URL_PATH), '/app/uploads/') ? $url : null;
    }

    private function download(string $url, string $alt, bool $quiet): ?string
    {
        $bytes = $this->site->photo($url);
        if ($bytes === null) {
            if (! $quiet) {
                $this->report->count('foto', 'mislukt');
                $this->report->warn("Foto niet op te halen: {$url}");
            }

            return null;
        }
        $media = new Media([
            'title' => Str::limit(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_FILENAME), 120, ''),
            'alt_text' => Str::limit($alt, 300, ''),
        ]);
        $media->id = (string) Str::uuid7();
        $media->source = MediaSource::Import;
        $media->status = MediaStatus::Processing;
        $media->legacy_url = $url;
        $media->save();
        try {
            Storage::disk(Media::INCOMING_DISK)->put($media->id, $bytes);
            ProcessUploadJob::dispatchSync($media->id, $media->id);
        } catch (\Throwable $error) {
            // No half-finished row: the next run tries this photo again.
            $media->delete();
            Storage::disk(Media::INCOMING_DISK)->delete($media->id);
            $this->report->count('foto', 'mislukt');
            $this->report->warn("Foto niet verwerkt ({$error->getMessage()}): {$url}");

            return null;
        }

        if ($media->refresh()->status !== MediaStatus::Ready) {
            // Rejected by the upload processing: remove the row too, so a corrected photo is fetched again next run.
            $media->delete();
            Storage::disk(Media::INCOMING_DISK)->delete($media->id);
            $this->report->count('foto', 'mislukt');
            $this->report->warn("Foto niet bruikbaar (te klein of geen jpg/png/webp): {$url}");

            return null;
        }
        $this->report->count('foto', 'nieuw');

        return $media->id;
    }
}
