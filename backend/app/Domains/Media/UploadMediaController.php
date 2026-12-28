<?php

namespace App\Domains\Media;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * POST /api/media: stores the upload on the private incoming disk and queues the job that makes the variants. Answers
 * 202 with the photo in status "processing"; the screen polls GET /api/media/{media} until it is ready.
 */
class UploadMediaController
{
    public function __invoke(UploadMediaRequest $request, AuditLog $audit): JsonResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');

        // Row, incoming file and audit entry together: a failing write leaves no row stuck on "processing". The job
        // is queued after the commit, so a worker always finds the row.
        $mediaId = (string) Str::uuid7();
        try {
            [$media, $path] = DB::transaction(function () use ($request, $file, $audit, $mediaId): array {
                $media = new Media([
                    'title' => $request->string('title')->trim()->value(),
                    'alt_text' => $request->string('alt_text')->trim()->value(),
                ]);
                $media->id = $mediaId;
                $media->source = MediaSource::Upload;
                $media->status = MediaStatus::Processing;
                $userId = $request->user()?->getAuthIdentifier();
                $media->uploaded_by = is_string($userId) ? $userId : null;
                $media->save();

                $path = $file->storeAs('', $mediaId, Media::INCOMING_DISK);
                if (! is_string($path) || $path === '') {
                    throw new RuntimeException('The upload could not be stored.');
                }
                $audit->record('media.uploaded', $media->uploaded_by, $media);

                return [$media, $path];
            });
        } catch (Throwable $failure) {
            // Remove a file that was written before the failure; a broken disk must not hide the original error.
            rescue(fn () => Storage::disk(Media::INCOMING_DISK)->delete($mediaId), report: false);
            throw $failure;
        }
        try {
            ProcessUploadJob::dispatch($media->id, $path);
        } catch (Throwable $failure) {
            // Without a job the row would stay "processing" for ever: drop the upload and mark the row failed. Both in
            // their own rescue, so the dispatch error always decides the response.
            rescue(fn () => Storage::disk(Media::INCOMING_DISK)->delete($path), report: false);
            rescue(function () use ($media): void {
                $media->status = MediaStatus::Failed;
                $media->failure_reason = 'Het verwerken kon niet starten. Upload de foto opnieuw.';
                $media->save();
            });
            throw $failure;
        }

        return response()->json(MediaPresenter::detail($media->refresh()), 202);
    }
}
