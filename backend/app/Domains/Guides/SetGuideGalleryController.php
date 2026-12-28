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
 * PUT /api/reisleiders/{guide}/galerij: replaces the gallery with the given library photos in this order
 * ({"media_ids": [uuid, ...]}, at most 40, an empty list empties the gallery). The photos are locked FOR SHARE.
 */
class SetGuideGalleryController
{
    public const MAX_PHOTOS = 40;

    public function __invoke(Request $request, Guide $guide, AuditLog $audit, MediaCatalog $media, GuidePresenter $presenter): JsonResponse
    {
        $request->validate(
            ['media_ids' => ['present', 'array', 'max:'.self::MAX_PHOTOS], 'media_ids.*' => ['uuid', 'distinct']],
            ['media_ids.max' => 'Een galerij heeft hooguit '.self::MAX_PHOTOS.' foto\'s.'],
            ['media_ids' => 'foto\'s', 'media_ids.*' => 'foto'],
        );
        $ids = array_values(array_filter((array) $request->input('media_ids', []), is_string(...)));
        $userId = $request->user()?->getAuthIdentifier();

        DB::transaction(function () use ($request, $guide, $ids, $audit, $media, $userId): void {
            if (! $media->lockReady($ids)) {
                throw ValidationException::withMessages(['media_ids' => 'Kies alleen foto\'s uit de fotobibliotheek die klaar zijn.']);
            }
            $locked = Guide::query()->lockForUpdate()->findOrFail($guide->id);
            SeenVersion::check($request, $locked->updated_at, Guide::CHANGED_MEANWHILE);
            if ($locked->galleryIds() === $ids) {
                return;
            }
            GalleryItem::query()->where('guide_id', $locked->id)->delete();
            GalleryItem::query()->insert(array_map(
                fn (string $id, int $position): array => ['guide_id' => $locked->id, 'media_id' => $id, 'position' => $position],
                $ids, array_keys($ids)));
            $locked->touch();
            $audit->record('guide.gallery_set', is_string($userId) ? $userId : null, $locked, ['count' => count($ids)]);
            $guide->setRawAttributes($locked->getAttributes(), true);
        });

        return response()->json($presenter->detail($guide));
    }
}
