<?php

namespace App\Domains\Guides;

use App\Domains\Audit\AuditLog;
use App\Domains\Media\MediaCatalog;
use App\Support\Http\SeenVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PUT /api/reisleiders/{guide}/foto/{kind}: sets the portrait ("portret") or the second photo ("kopfoto") from the
 * library ({"media_id": uuid}) or removes it ({"media_id": null}). The photo is locked FOR SHARE until the save.
 */
class SetGuidePhotoController
{
    public function __invoke(Request $request, Guide $guide, GuidePhoto $kind, AuditLog $audit, MediaCatalog $media, GuidePresenter $presenter): JsonResponse
    {
        $request->validate(['media_id' => ['present', 'nullable', 'uuid']], [], ['media_id' => 'foto']);
        $mediaId = $request->input('media_id');
        $mediaId = is_string($mediaId) ? $mediaId : null;
        $userId = $request->user()?->getAuthIdentifier();

        DB::transaction(function () use ($request, $guide, $kind, $mediaId, $audit, $media, $userId): void {
            if ($mediaId !== null && ! $media->lockReady([$mediaId])) {
                throw ValidationException::withMessages(['media_id' => 'Kies een foto uit de fotobibliotheek die klaar is.']);
            }
            $locked = Guide::query()->lockForUpdate()->findOrFail($guide->id);
            SeenVersion::check($request, $locked->updated_at, Guide::CHANGED_MEANWHILE);
            $locked->setAttribute($kind->column(), $mediaId);
            if ($locked->isDirty()) {
                $locked->save();
                $audit->record('guide.photo_set', is_string($userId) ? $userId : null, $locked, ['kind' => $kind->value, 'media_id' => $mediaId]);
            }
            $guide->setRawAttributes($locked->getAttributes(), true);
        });

        return response()->json($presenter->detail($guide));
    }
}
