<?php

namespace App\Domains\Guides;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/reisleiders/{guide}: one guide with the profile, photos and gallery.
 */
class ShowGuideController
{
    public function __invoke(Guide $guide, GuidePresenter $presenter): JsonResponse
    {
        return response()->json($presenter->detail($guide));
    }
}
