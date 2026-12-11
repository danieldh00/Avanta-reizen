<?php

namespace App\Domains\Media;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;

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
        $userId = $request->user()?->getAuthIdentifier();

        $media = new Media([
            'title' => $request->string('title')->trim()->value(),
            'alt_text' => $request->string('alt_text')->trim()->value(),
        ]);
        $media->source = MediaSource::Upload;
        $media->status = MediaStatus::Processing;
        $media->uploaded_by = is_string($userId) ? $userId : null;
        $media->save();

        $path = (string) $file->storeAs('', $media->id, Media::INCOMING_DISK);
        $audit->record('media.uploaded', $media->uploaded_by, $media);
        ProcessUploadJob::dispatch($media->id, $path);

        return response()->json(MediaPresenter::detail($media->refresh()), 202);
    }
}
