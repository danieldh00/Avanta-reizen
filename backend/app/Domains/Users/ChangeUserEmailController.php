<?php

namespace App\Domains\Users;

use App\Domains\Identity\User;
use App\Support\Http\LimitKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** PUT /api/gebruikers/{user}/e-mailadres: another login address for a user (right `gebruikers`). */
class ChangeUserEmailController
{
    public function __invoke(Request $request, User $user, UserEmailChanger $changer): JsonResponse
    {
        $request->merge(['email' => LimitKey::email($request)]);
        $request->validate(['email' => UserEmailRules::for($user)]);
        /** @var User $actor */
        $actor = $request->user();
        $changer->change($actor, $user, $request->string('email')->value(), $request->hasSession() ? $request->session()->getId() : null);

        return response()->json(['data' => ['id' => $user->id, 'email' => $user->email, 'invite_pending' => $user->hasPendingInvite()]]);
    }
}
