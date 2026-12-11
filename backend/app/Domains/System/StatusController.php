<?php

namespace App\Domains\System;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/status: name and version of the application. No personal data, no configuration details.
 */
final class StatusController
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'name' => config('app.name'),
            'version' => config('app.version'),
        ]);
    }
}
