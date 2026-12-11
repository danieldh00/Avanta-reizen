<?php

namespace App\Domains\Identity;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/user: the logged-in user as the SPA needs it (no password, token or other personal data).
 */
class CurrentUserController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'may_stay_logged_in' => $user->mayStayLoggedIn(),
        ]);
    }
}
