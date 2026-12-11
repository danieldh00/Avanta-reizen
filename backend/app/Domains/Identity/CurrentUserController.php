<?php

namespace App\Domains\Identity;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/user: the logged-in user as the SPA needs it (no password, token or other personal data). The rights let
 * the SPA hide what the user may not use; the server still checks every request.
 */
class CurrentUserController
{
    public function __invoke(Request $request, TwoFactorRequirement $twoFactor): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role?->value,
            'role_label' => $user->role?->label(),
            'permissions' => array_map(fn (Permission $permission): string => $permission->value, $user->permissions()),
            'trip_scoped' => $user->role?->isTripScoped() ?? false,
            'may_stay_logged_in' => $user->mayStayLoggedIn(),
            'two_factor_enabled' => $user->hasTwoFactor(),
            'two_factor_required' => $twoFactor->appliesTo($user),
        ]);
    }
}
