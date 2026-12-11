<?php

namespace App\Domains\Media;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\JsonResponse;

/**
 * PATCH /api/media/{media}: changes the texts of a photo.
 */
class UpdateMediaController
{
    public function __invoke(UpdateMediaRequest $request, Media $media, AuditLog $audit): JsonResponse
    {
        $media->fill($request->texts());
        if ($media->isDirty()) {
            $changed = implode(',', array_keys($media->getDirty()));
            $media->save();
            $userId = $request->user()?->getAuthIdentifier();
            $audit->record('media.updated', is_string($userId) ? $userId : null, $media, ['fields' => $changed]);
        }

        return response()->json(MediaPresenter::detail($media));
    }
}
