<?php

namespace App\Domains\Trips;

use App\Domains\Audit\AuditLog;
use App\Domains\Redirects\RedirectRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/reistypes-en-landen/{category}/samenvoegen ({"target_id": uuid}): merges a duplicate into another
 * category of the same kind. The photos and trips of the source move to the target and the source is deleted.
 * Another kind is refused, so photos of a country never end up on a travel type. The old address gets a 301 to the
 * target.
 */
class MergeCategoryController
{
    public function __invoke(Request $request, TripCategory $category, AuditLog $audit, RedirectRegistry $redirects): JsonResponse
    {
        $request->validate(['target_id' => ['required', 'uuid']], [], ['target_id' => 'doel']);
        $targetId = $request->string('target_id')->value();
        if ($targetId === $category->id) {
            throw ValidationException::withMessages(['target_id' => 'Kies een andere categorie om mee samen te voegen.']);
        }
        $userId = $request->user()?->getAuthIdentifier();

        $target = DB::transaction(function () use ($category, $targetId, $audit, $userId, $redirects): TripCategory {
            // Lock both rows in id order, so two merges at the same time cannot deadlock.
            $rows = TripCategory::query()->whereKey([$category->id, $targetId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $rows->get($category->id);
            $target = $rows->get($targetId);
            if ($source === null) {
                abort(404);
            }
            if ($target === null) {
                throw ValidationException::withMessages(['target_id' => 'Deze categorie bestaat niet meer.']);
            }
            if ($source->kind !== $target->kind) {
                throw ValidationException::withMessages(['target_id' => 'Voeg alleen samen met een categorie van dezelfde soort.']);
            }
            DB::statement(
                'INSERT INTO media_countries (media_id, category_id) SELECT media_id, ? FROM media_countries WHERE category_id = ? ON CONFLICT DO NOTHING',
                [$target->id, $source->id],
            );
            DB::statement(
                'INSERT INTO trip_category_links (trip_id, category_id) SELECT trip_id, ? FROM trip_category_links WHERE category_id = ? ON CONFLICT DO NOTHING',
                [$target->id, $source->id],
            );
            DB::table('trip_category_links')->where('category_id', $source->id)->delete();
            $audit->record('trip_category.merged', is_string($userId) ? $userId : null, $target, ['source' => $source->slug, 'source_id' => $source->id]);
            $source->delete();
            $redirects->recordMove(TripCategory::publicPath($source->slug), TripCategory::publicPath($target->slug),
                'Samengevoegd met '.$target->name, is_string($userId) ? $userId : null);

            return $target;
        });

        return response()->json(CategoryPresenter::detail($target->load('image')->loadCount('photos')));
    }
}
