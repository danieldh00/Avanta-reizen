<?php

namespace App\Domains\Account;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use App\Domains\Identity\UserSessions;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/**
 * Forgotten password. POST /api/auth/wachtwoord-vergeten sends a link; the answer is always the same, so it reveals
 * no accounts. POST /api/auth/wachtwoord-herstellen sets the new password with the token from the mail, ends every
 * session and sends the security mail.
 */
class PasswordResetController
{
    public const SENT_MESSAGE = 'Als dit adres bij ons bekend is, ontvang je binnen enkele minuten een e-mail met een link.';

    public function __construct(private readonly AuditLog $audit, private readonly UserSessions $sessions) {}

    public function requestLink(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'string', 'email', 'max:254']]);
        $email = $request->string('email')->lower()->value();

        // The lookup, the token and the mail run after the answer is sent, so the time of the answer does not reveal
        // whether the address exists. A blocked user gets no link; every address gets the same answer.
        app()->terminating(function () use ($email): void {
            $user = User::query()->where('email', $email)->first();
            if ($user === null || $user->isBlocked()) {
                return;
            }
            $this->broker()->sendResetLink(
                ['email' => $email],
                function (User $user, string $token): void {
                    $user->notify(new ResetPasswordNotification($token));
                    $this->audit->record('user.password_reset_requested', null, $user);
                },
            );
        });

        return response()->json(['message' => self::SENT_MESSAGE]);
    }

    public function reset(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string', 'max:200'],
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = $this->broker()->reset(
            [
                'email' => $request->string('email')->lower()->value(),
                'token' => $request->string('token')->value(),
                'password' => $request->string('password')->value(),
            ],
            function (User $user, string $password): void {
                if ($user->isBlocked()) {
                    throw ValidationException::withMessages(['email' => __('passwords.token')]);
                }
                // The link came through the user's mailbox, so the address is verified as well.
                $user->forceFill(['password' => $password, 'email_verified_at' => $user->email_verified_at ?? now()]);
                $this->sessions->end($user);
                $this->audit->record('user.password_reset', $user->id, $user);
                $user->notify(new PasswordChangedNotification(now()->toImmutable()));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            // Same message for an unknown address and a wrong or expired token.
            throw ValidationException::withMessages(['email' => __('passwords.token')]);
        }

        return response()->json(['message' => 'Je nieuwe wachtwoord is ingesteld. Je kunt nu inloggen.']);
    }

    private function broker(): PasswordBroker
    {
        $broker = Password::broker('users');
        assert($broker instanceof PasswordBroker);

        return $broker;
    }
}
