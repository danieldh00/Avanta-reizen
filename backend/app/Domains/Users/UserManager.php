<?php

namespace App\Domains\Users;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\Role;
use App\Domains\Identity\TwoFactorChangedNotification;
use App\Domains\Identity\User;
use App\Domains\Identity\UserSessions;
use App\Domains\Mail\MailServer;
use App\Domains\Settings\SettingsService;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The changes of user management, each with its audit entry in the same transaction. Guards against locking the
 * organisation out: nobody changes their own role or blocks themselves, and the last active administrator stays.
 */
class UserManager
{
    public function __construct(private readonly AuditLog $audit, private readonly UserSessions $sessions, private readonly SettingsService $settings) {}

    /** Whether an invitation really goes out; without a mail server the screen says so. */
    public function canMail(): bool
    {
        return MailServer::fromSettings($this->settings)->isConfigured();
    }

    /** Creates a user without a usable password and sends the invitation (queued mail). */
    public function invite(User $actor, string $name, string $email, ?Role $role): User
    {
        $user = DB::transaction(function () use ($actor, $name, $email, $role): User {
            $user = new User(['name' => $name, 'email' => $email, 'password' => Str::random(64)]);
            $user->role = $role;
            $user->save();
            $this->audit->record('user.invited', $actor->id, $user, ['role' => $role?->value]);

            return $user;
        });
        $this->sendInvite($user);

        return $user;
    }

    /**
     * Sends a new invitation; the previous link stops working. Only for an account that is not in use yet: for an
     * active account the link would overwrite a password the user chose (forgotten password is a separate flow).
     */
    public function resendInvite(User $actor, User $user): void
    {
        if (! $user->hasPendingInvite() || $user->isBlocked()) {
            throw ValidationException::withMessages(['user' => 'Deze gebruiker heeft geen openstaande uitnodiging.']);
        }
        $token = DB::transaction(function () use ($actor, $user): string {
            $this->audit->record('user.invite_resent', $actor->id, $user);

            return $this->inviteBroker()->createToken($user);
        });
        $user->notify(new InviteNotification($token));
    }

    /**
     * Switches off two-factor authentication of another user who lost access to the authenticator app. The user sets it
     * up again under Mijn account (and must, when the setting requires it). One's own goes through Mijn account.
     */
    public function resetTwoFactor(User $actor, User $user): User
    {
        $this->guardOwnAccount($actor, $user, 'user', 'Zet je eigen tweestapsverificatie uit onder Mijn account.');
        if ($user->two_factor_secret === null) {
            throw ValidationException::withMessages(['user' => 'Deze gebruiker heeft geen tweestapsverificatie.']);
        }
        DB::transaction(function () use ($actor, $user): void {
            $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
            $this->audit->record('user.two_factor_reset', $actor->id, $user);
        });
        $user->notify(new TwoFactorChangedNotification(false, now()->toImmutable(), byAdministrator: true));

        return $user;
    }

    /** Changes name and role. */
    public function update(User $actor, User $user, string $name, ?Role $role, ?string $guideId = null): User
    {
        if ($role !== $user->role) {
            $this->guardOwnAccount($actor, $user, 'role', 'Je kunt je eigen rol niet wijzigen.');
        }

        return DB::transaction(function () use ($actor, $user, $name, $role, $guideId): User {
            if ($role !== Role::Administrator) {
                $this->guardLastAdministrator($user, 'role');
            }
            $before = $user->role?->value;
            $guideBefore = $user->guide_id;
            $user->name = $name;
            $user->role = $role;
            $user->guide_id = $guideId;
            if ($before !== $role?->value && ! $user->mayStayLoggedIn()) {
                // "Ingelogd blijven" from the old role must not outlive it (docs/adr/0007).
                $user->setRememberToken(Str::random(60));
            }
            $user->save();
            $changes = ['role_before' => $before, 'role' => $role?->value];
            if ($guideBefore !== $guideId) {
                // Ids only, never names (the audit log outlives the guide profile).
                $changes += ['guide_id_before' => $guideBefore, 'guide_id' => $guideId];
            }
            $this->audit->record('user.updated', $actor->id, $user, $changes);

            return $user;
        });
    }

    /** Blocks the user and ends all of their sessions, including "Ingelogd blijven". */
    public function block(User $actor, User $user): User
    {
        $this->guardOwnAccount($actor, $user, 'user', 'Je kunt jezelf niet blokkeren.');

        return DB::transaction(function () use ($actor, $user): User {
            $this->guardLastAdministrator($user, 'user');
            $user->blocked_at = now()->toImmutable();
            $this->sessions->end($user);
            $this->audit->record('user.blocked', $actor->id, $user);

            return $user;
        });
    }

    /** Lifts a block; the user logs in again with their own password. */
    public function unblock(User $actor, User $user): User
    {
        return DB::transaction(function () use ($actor, $user): User {
            $user->blocked_at = null;
            $user->save();
            $this->audit->record('user.unblocked', $actor->id, $user);

            return $user;
        });
    }

    private function sendInvite(User $user): void
    {
        $user->notify(new InviteNotification($this->inviteBroker()->createToken($user)));
    }

    private function inviteBroker(): PasswordBroker
    {
        $broker = Password::broker('invites');
        assert($broker instanceof PasswordBroker);

        return $broker;
    }

    private function guardOwnAccount(User $actor, User $user, string $field, string $message): void
    {
        if ($actor->is($user)) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /**
     * Runs inside the transaction of the change. Locks the rows of the active administrators first, so two
     * administrators who demote or block each other at the same time cannot both pass: the second one waits and
     * then sees the first change. Nothing to guard when the user is no active administrator (read under the lock).
     */
    private function guardLastAdministrator(User $user, string $field): void
    {
        $active = User::query()
            ->where('role', Role::Administrator->value)
            ->whereNull('blocked_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');
        if (! $active->contains($user->id)) {
            return;
        }
        if ($active->count() === 1) {
            throw ValidationException::withMessages([$field => 'Er moet minstens één actieve beheerder blijven.']);
        }
    }
}
