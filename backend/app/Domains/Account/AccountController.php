<?php

namespace App\Domains\Account;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use App\Domains\Identity\UserSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * The logged-in user's own account (Mijn account): change the name, change the password (ends the other sessions,
 * security mail) and log out everywhere. E-mail address and role are changed by an administrator.
 */
class AccountController
{
    public function __construct(private readonly AuditLog $audit, private readonly UserSessions $sessions) {}

    /** PATCH /api/account: the display name. */
    public function update(Request $request): JsonResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:120']]);
        $user = $this->user($request);

        DB::transaction(function () use ($user, $request): void {
            $user->name = trim($request->string('name')->value());
            $user->save();
            $this->audit->record('account.updated', $user->id, $user);
        });

        return response()->json(['data' => ['name' => $user->name]]);
    }

    /**
     * PUT /api/account/wachtwoord: needs the current password. The current session stays; every other session and
     * "Ingelogd blijven" elsewhere end.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', PasswordRule::defaults()],
        ]);
        $user = $this->user($request);

        DB::transaction(function () use ($user, $request): void {
            $user->password = $request->string('password')->value();
            $this->sessions->end($user, $request->session()->getId());
            $this->audit->record('user.password_changed', $user->id, $user);
        });
        $request->session()->regenerate();
        $user->notify(new PasswordChangedNotification(now()->toImmutable()));

        return response()->json(['message' => 'Je wachtwoord is gewijzigd. Op je andere apparaten ben je uitgelogd.']);
    }

    /** POST /api/account/overal-uitloggen: ends every session, this one included. */
    public function logoutEverywhere(Request $request): Response
    {
        $user = $this->user($request);

        DB::transaction(function () use ($user): void {
            $this->sessions->end($user);
            $this->audit->record('user.logged_out_everywhere', $user->id, $user);
        });
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
