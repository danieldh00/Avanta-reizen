<?php

namespace App\Domains\Media;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/media/{media}: one photo with all variants.
 */
class ShowMediaController
{
    public function __invoke(Media $media): JsonResponse
    {
        return response()->json(MediaPresenter::detail($media));
    }
}
