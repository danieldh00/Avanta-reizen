<?php

namespace App\Domains\Persons;

use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/deelnemers/{person}: name, address, contact, consents and per block whether it is filled and whether the
 * viewer may see it. The contents of a block are not in here.
 */
class ShowPersonController
{
    public function __invoke(Request $request, Person $person): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);

        return response()->json(['data' => PersonPresenter::detail($person, $viewer)]);
    }
}
