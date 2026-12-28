<?php

namespace App\Domains\Media;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Makes the WebP variants of an uploaded photo, then removes the upload. A photo that is no usable image, or whose
 * upload is missing, ends as "failed" without a retry; the reason stays with the photo for the office, and goes to the
 * log with the media id only (no file name or other personal data).
 */
class ProcessUploadJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public readonly string $mediaId, public readonly string $incomingPath) {}

    public function handle(ImageProcessor $processor): void
    {
        $media = Media::query()->find($this->mediaId);
        $incoming = Storage::disk(Media::INCOMING_DISK);
        if ($media === null || $media->status !== MediaStatus::Processing) {
            $incoming->delete($this->incomingPath);

            return;
        }
        // The incoming disk is not in the backup: after a restore the upload can be gone. Retrying cannot help,
        // so the photo ends as "failed" and the office can upload it again.
        if (! $incoming->exists($this->incomingPath)) {
            $this->markFailed($media, 'incoming_missing', 'Het geüploade bestand is er niet meer. Upload de foto opnieuw.');

            return;
        }

        try {
            $result = $processor->process((string) $incoming->get($this->incomingPath));
        } catch (ImageRejected $rejected) {
            $this->markFailed($media, $rejected->getMessage(), $rejected->getMessage());

            return;
        }

        $media->variants = $this->store($media->id, $result['variants']);
        $media->width = $result['width'];
        $media->height = $result['height'];
        $media->bytes = array_sum(array_map(strlen(...), $result['variants']));
        $media->status = MediaStatus::Ready;
        $media->save();
        $incoming->delete($this->incomingPath);
    }

    /**
     * Writes the variants as <first two characters of the id>/<id>-<width>.webp.
     *
     * @param  array<int, string>  $variants
     * @return array<int, string> width => path
     */
    private function store(string $mediaId, array $variants): array
    {
        $paths = [];
        foreach ($variants as $width => $bytes) {
            $path = substr($mediaId, 0, 2).'/'.$mediaId.'-'.$width.'.webp';
            Storage::disk(Media::DISK)->put($path, $bytes);
            $paths[$width] = $path;
        }

        return $paths;
    }

    /**
     * @param  string  $reason  for the log
     * @param  string  $explanation  for the office
     */
    private function markFailed(Media $media, string $reason, string $explanation): void
    {
        $media->failure_reason = $explanation;
        $media->status = MediaStatus::Failed;
        $media->save();
        Storage::disk(Media::INCOMING_DISK)->delete($this->incomingPath);
        Log::warning('media.upload_rejected', ['media_id' => $media->id, 'reason' => $reason]);
    }

    public function failed(?Throwable $exception): void
    {
        $media = Media::query()->find($this->mediaId);
        if ($media !== null && $media->status === MediaStatus::Processing) {
            $this->markFailed($media, $exception === null ? 'unknown' : $exception::class, 'Het verwerken is onverwacht gestopt. Upload de foto opnieuw.');
        }
    }
}
