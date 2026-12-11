<?php

namespace App\Domains\Trips;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * POST /api/reistypes-en-landen: creates a travel type, destination or other category.
 */
class StoreCategoryController
{
    public function __invoke(CategoryRequest $request, AuditLog $audit): JsonResponse
    {
        $userId = $request->user()?->getAuthIdentifier();
        $category = DB::transaction(function () use ($request, $audit, $userId): TripCategory {
            $category = TripCategory::create($request->values());
            $audit->record('trip_category.created', is_string($userId) ? $userId : null, $category, ['kind' => $category->kind->value]);

            return $category;
        });

        return response()->json(CategoryPresenter::detail($category->refresh()->loadCount('photos')), 201);
    }
}
