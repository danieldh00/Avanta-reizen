<?php

namespace App\Domains\Media;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * DELETE /api/media/{media}: removes a photo and its files. Domains that use photos (trips, guides, pages) refuse
 * the delete through their foreign keys once they exist; the row goes first, the files only after the commit.
 */
class DeleteMediaController
{
    public function __invoke(Request $request, Media $media, AuditLog $audit): Response
    {
        $paths = array_values($media->variants);
        $userId = $request->user()?->getAuthIdentifier();
        DB::transaction(function () use ($media, $audit, $userId): void {
            $audit->record('media.deleted', is_string($userId) ? $userId : null, $media);
            $media->delete();
        });
        Storage::disk(Media::DISK)->delete($paths);

        return response()->noContent();
    }
}
