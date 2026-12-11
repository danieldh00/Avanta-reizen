<?php

namespace App\Domains\Trips;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/reistypes-en-landen/{category}: one category with its photo.
 */
class ShowCategoryController
{
    public function __invoke(TripCategory $category): JsonResponse
    {
        return response()->json(CategoryPresenter::detail($category->loadCount('photos')));
    }
}
