<?php

namespace App\Domains\Users;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use App\Domains\Identity\UserSessions;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/auth/uitnodiging: sets the first password with the token from the invitation mail. The user logs in
 * afterwards on the normal login screen. A blocked user, or an account that is
 * already in use, cannot use an invitation.
 */
class AcceptInviteController
{
    public function __construct(private readonly AuditLog $audit, private readonly UserSessions $sessions) {}

    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string', 'max:200'],
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::broker('invites')->reset(
            [
                'email' => $request->string('email')->lower()->value(),
                'token' => $request->string('token')->value(),
                'password' => $request->string('password')->value(),
            ],
            function (User $user, string $password): void {
                // An account in use keeps the password its user chose; "wachtwoord vergeten" is the way to change it.
                if ($user->isBlocked() || ! $user->hasPendingInvite()) {
                    throw ValidationException::withMessages(['email' => __('passwords.token')]);
                }
                $user->forceFill(['password' => $password, 'email_verified_at' => $user->email_verified_at ?? now()]);
                // A new password ends every existing session of the account (saves the user as well).
                $this->sessions->end($user);
                $this->audit->record('user.invite_accepted', $user->id, $user);
                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            // Same message for an unknown address and a wrong or expired token: the answer reveals no accounts.
            throw ValidationException::withMessages(['email' => __('passwords.token')]);
        }

        return response()->json(['message' => 'Je wachtwoord is ingesteld. Je kunt nu inloggen.']);
    }
}
