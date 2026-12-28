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
 * PUT /api/reizen/{trip}/galerij: replaces the gallery with the given library photos in this order
 * ({"media_ids": [uuid, ...]}, at most 40). The photos are locked FOR SHARE.
 */
class SetTripGalleryController
{
    public const MAX_PHOTOS = 40;

    public function __invoke(Request $request, Trip $trip, AuditLog $audit, MediaCatalog $media, TripPresenter $presenter): JsonResponse
    {
        $request->validate(
            ['media_ids' => ['present', 'array', 'max:'.self::MAX_PHOTOS], 'media_ids.*' => ['uuid', 'distinct']],
            ['media_ids.max' => 'Een galerij heeft hooguit '.self::MAX_PHOTOS.' foto\'s.'],
            ['media_ids' => 'foto\'s', 'media_ids.*' => 'foto'],
        );
        $ids = array_values(array_filter((array) $request->input('media_ids', []), is_string(...)));
        $userId = $request->user()?->getAuthIdentifier();

        DB::transaction(function () use ($request, $trip, $ids, $audit, $media, $userId): void {
            if (! $media->lockReady($ids)) {
                throw ValidationException::withMessages(['media_ids' => 'Kies alleen foto\'s uit de fotobibliotheek die klaar zijn.']);
            }
            $locked = Trip::query()->lockForUpdate()->findOrFail($trip->id);
            SeenVersion::check($request, $locked->updated_at, Trip::CHANGED_MEANWHILE);
            if ($locked->galleryIds() === $ids) {
                return;
            }
            TripGallery::replace($locked->id, $ids);
            $locked->touch();
            $audit->record('trip.gallery_set', is_string($userId) ? $userId : null, $locked, ['count' => count($ids)]);
            $trip->setRawAttributes($locked->getAttributes(), true);
        });

        return response()->json($presenter->detail($trip));
    }
}
