<?php

namespace App\Domains\Media;

use App\Domains\Audit\AuditLog;
use App\Domains\Trips\CategoryKind;
use App\Domains\Trips\TripCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PATCH /api/media/{media}: changes the texts of a photo and the countries on it. The chosen countries are locked
 * FOR SHARE and checked again inside the transaction: the request rule ran before it, and a country without photos
 * may get another kind in the meantime (UpdateCategoryController locks the row FOR UPDATE for that).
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
                $this->lockCountries($countryIds);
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

    /**
     * Locks the chosen countries and refuses the change when one of them is gone or no destination anymore.
     *
     * @param  list<string>  $countryIds
     */
    private function lockCountries(array $countryIds): void
    {
        // FOR SHARE cannot go with count(): lock and read the rows, then count the destinations among them.
        $countries = TripCategory::query()->whereKey($countryIds)->sharedLock()->get(['id', 'kind']);
        $destinations = $countries->filter(fn (TripCategory $country): bool => $country->kind === CategoryKind::Destination)->count();
        if ($destinations !== count($countryIds)) {
            throw ValidationException::withMessages(['country_ids' => 'Kies alleen landen uit de lijst.']);
        }
    }
}
