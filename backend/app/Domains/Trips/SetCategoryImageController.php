<?php

namespace App\Domains\Trips;

use App\Domains\Audit\AuditLog;
use App\Domains\Media\Media;
use App\Domains\Media\MediaStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PUT /api/reistypes-en-landen/{category}/foto: sets the photo of a category ({"media_id": uuid}) or removes it
 * ({"media_id": null}). Only a processed photo from the library; the photo row is locked FOR SHARE, so it cannot be
 * deleted between the check and the save (the foreign key would then empty the field anyway).
 */
class SetCategoryImageController
{
    public function __invoke(Request $request, TripCategory $category, AuditLog $audit): JsonResponse
    {
        $request->validate(['media_id' => ['present', 'nullable', 'uuid']], [], ['media_id' => 'foto']);
        $mediaId = $request->input('media_id');
        $userId = $request->user()?->getAuthIdentifier();

        DB::transaction(function () use ($category, $mediaId, $audit, $userId): void {
            if (is_string($mediaId)) {
                $photo = Media::query()->whereKey($mediaId)->sharedLock()->first(['id', 'status']);
                if ($photo === null || $photo->status !== MediaStatus::Ready) {
                    throw ValidationException::withMessages(['media_id' => 'Kies een foto uit de fotobibliotheek die klaar is.']);
                }
            }
            $category->image_media_id = is_string($mediaId) ? $mediaId : null;
            if ($category->isDirty()) {
                $category->save();
                $audit->record('trip_category.image_set', is_string($userId) ? $userId : null, $category, ['media_id' => $category->image_media_id]);
            }
        });

        return response()->json(CategoryPresenter::detail($category->load('image')->loadCount('photos')));
    }
}
