<?php

namespace App\Domains\Media;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * PATCH /api/media/{media}: changes the texts of a photo and the countries on it.
 */
class UpdateMediaController
{
    public function __invoke(UpdateMediaRequest $request, Media $media, AuditLog $audit): JsonResponse
    {
        $userId = $request->user()?->getAuthIdentifier();
        $actorId = is_string($userId) ? $userId : null;
        DB::transaction(function () use ($request, $media, $audit, $actorId): void {
            $changed = [];
            $media->fill($request->texts());
            if ($media->isDirty()) {
                $changed = array_keys($media->getDirty());
                $media->save();
            }
            $countryIds = $request->countryIds();
            if ($countryIds !== null) {
                $sync = $media->countries()->sync($countryIds);
                if ($sync['attached'] !== [] || $sync['detached'] !== []) {
                    $changed[] = 'countries';
                }
            }
            if ($changed !== []) {
                $audit->record('media.updated', $actorId, $media, ['fields' => implode(',', $changed)]);
            }
        });

        return response()->json(MediaPresenter::detail($media));
    }
}
