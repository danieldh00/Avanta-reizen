<?php

namespace App\Domains\Users;

use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Support\PublicForms\VisitorAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/public/beheerder-actief {email}: whether this address belongs to an administrator who is not blocked.
 * Only for the existing app itself (shared site token); anyone else gets 403, so it never tells who has an account.
 */
class ActiveAdminController
{
    public function __invoke(Request $request): JsonResponse
    {
        if (! VisitorAddress::isSite($request)) {
            return response()->json(['message' => 'Alleen de website zelf mag dit opvragen.'], 403);
        }
        $request->validate(['email' => ['required', 'string', 'max:254']]);
        $email = mb_strtolower($request->string('email')->trim()->value());

        return response()->json(['active' => User::query()
            ->whereRaw('lower(email) = ?', [$email])
            ->where('role', Role::Administrator->value)
            ->whereNull('blocked_at')
            ->exists()]);
    }
}
