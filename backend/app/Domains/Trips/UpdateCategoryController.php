<?php

namespace App\Domains\Trips;

use App\Domains\Audit\AuditLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PATCH /api/reistypes-en-landen/{category}: changes a category. A country with photos keeps its kind: another kind
 * would drop those photos from the country filter in the photo library.
 */
class UpdateCategoryController
{
    public function __invoke(CategoryRequest $request, TripCategory $category, AuditLog $audit): JsonResponse
    {
        $userId = $request->user()?->getAuthIdentifier();
        try {
            DB::transaction(function () use ($request, $category, $audit, $userId): void {
                $locked = TripCategory::query()->lockForUpdate()->findOrFail($category->id);
                $locked->fill($request->values());
                if ($locked->isDirty('kind') && $locked->photos()->exists()) {
                    throw ValidationException::withMessages(['kind' => 'Er hangen foto\'s aan dit land. Koppel die eerst los in de fotobibliotheek, of voeg samen met een ander land.']);
                }
                if ($locked->isDirty()) {
                    $changed = implode(',', array_keys($locked->getDirty()));
                    $locked->save();
                    $audit->record('trip_category.updated', is_string($userId) ? $userId : null, $locked, ['fields' => $changed]);
                }
                $category->setRawAttributes($locked->getAttributes(), true);
            });
        } catch (UniqueConstraintViolationException) {
            // The slug check in CategoryRequest runs before the transaction; a change at the same time wins.
            throw ValidationException::withMessages(['slug' => 'Deze slug is al in gebruik.']);
        }

        return response()->json(CategoryPresenter::detail($category->loadCount('photos')));
    }
}
