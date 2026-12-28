<?php

namespace App\Domains\Users;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use App\Domains\Identity\UserSessions;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Gives a user another login address. Links sent to the old address stop working, every session ends and the old
 * address gets a security mail. An account that is not in use yet gets a new invitation at the new address instead.
 */
class UserEmailChanger
{
    public function __construct(private readonly AuditLog $audit, private readonly UserSessions $sessions) {}

    /** @param  string|null  $currentSession  session of the actor, kept when they change their own address */
    public function change(User $actor, User $user, string $email, ?string $currentSession): void
    {
        $before = $user->email;
        if ($email === $before) {
            throw ValidationException::withMessages(['email' => 'Dit is al het e-mailadres van deze gebruiker.']);
        }
        DB::transaction(function () use ($actor, $user, $email, $currentSession): void {
            foreach (['users', 'invites'] as $broker) {
                $this->broker($broker)->deleteToken($user);
            }
            $user->email = $email;
            $this->sessions->end($user, $actor->is($user) ? $currentSession : null);
            // Without the addresses: the audit log outlives the account.
            $this->audit->record('user.email_changed', $actor->id, $user);
        });
        if (! $user->hasPendingInvite()) {
            Notification::route('mail', $before)->notify(new EmailChangedNotification($user->name, now()->toImmutable()));
        } elseif (! $user->isBlocked()) {
            $user->notify(new InviteNotification($this->broker('invites')->createToken($user)));
        }
    }

    private function broker(string $name): PasswordBroker
    {
        $broker = Password::broker($name);
        assert($broker instanceof PasswordBroker);

        return $broker;
    }
}
