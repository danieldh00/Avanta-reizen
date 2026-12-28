<?php

namespace App\Domains\Trips;

use App\Domains\Audit\AuditLog;
use App\Domains\Media\MediaCatalog;
use App\Support\Http\SeenVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PUT /api/reizen/{trip}/foto/{kind}: sets the photo at the top ("kop") or on the card ("kaart") from the library
 * ({"media_id": uuid}) or removes it ({"media_id": null}). The photo is locked FOR SHARE until the save.
 */
class SetTripPhotoController
{
    public function __invoke(Request $request, Trip $trip, TripPhoto $kind, AuditLog $audit, MediaCatalog $media, TripPresenter $presenter): JsonResponse
    {
        $request->validate(['media_id' => ['present', 'nullable', 'uuid']], [], ['media_id' => 'foto']);
        $mediaId = $request->input('media_id');
        $mediaId = is_string($mediaId) ? $mediaId : null;
        $userId = $request->user()?->getAuthIdentifier();

        DB::transaction(function () use ($request, $trip, $kind, $mediaId, $audit, $media, $userId): void {
            if ($mediaId !== null && ! $media->lockReady([$mediaId])) {
                throw ValidationException::withMessages(['media_id' => 'Kies een foto uit de fotobibliotheek die klaar is.']);
            }
            $locked = Trip::query()->lockForUpdate()->findOrFail($trip->id);
            SeenVersion::check($request, $locked->updated_at, Trip::CHANGED_MEANWHILE);
            $locked->setAttribute($kind->column(), $mediaId);
            if ($locked->isDirty()) {
                $locked->save();
                $audit->record('trip.photo_set', is_string($userId) ? $userId : null, $locked, ['kind' => $kind->value, 'media_id' => $mediaId]);
            }
            $trip->setRawAttributes($locked->getAttributes(), true);
        });

        return response()->json($presenter->detail($trip));
    }
}
