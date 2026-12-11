<?php

namespace App\Domains\Media;

use App\Domains\Trips\CountryDirectory;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/media/landen: the countries a photo can be linked to (id and name), for the right "media".
 */
class ListMediaCountriesController
{
    public function __invoke(CountryDirectory $countries): JsonResponse
    {
        return response()->json(['items' => $countries->all()]);
    }
}
