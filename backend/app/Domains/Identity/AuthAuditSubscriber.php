<?php

namespace App\Domains\Identity;

use App\Domains\Audit\AuditLog;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Records logins, failed attempts, lockouts and logouts in the audit log, plus the two-factor events (switched on
 * or off, new recovery codes, a used recovery code, a wrong code); switching on or off also sends a security mail. A failed attempt never stores the
 * e-mail address that was typed; only the user id when that address belongs to a user.
 */
class AuthAuditSubscriber
{
    public function __construct(private readonly AuditLog $audit) {}

    public function handleLogin(Login $event): void
    {
        $user = $event->user;
        $id = $user instanceof User ? $user->id : null;
        $this->audit->record('auth.login', $id, $user instanceof User ? $user : null, ['remember' => $event->remember]);
        if ($user instanceof User) {
            // Shown in user management; saveQuietly so updated_at keeps meaning "changed by someone".
            $user->forceFill(['last_login_at' => now()])->saveQuietly();
        }
    }

    public function handleFailed(Failed $event): void
    {
        $user = $event->user instanceof User ? $event->user : $this->userFor($event->credentials);
        $this->audit->record('auth.failed', null, $user, ['reason' => 'invalid_credentials']);
    }

    public function handleLockout(Lockout $event): void
    {
        $this->audit->record('auth.lockout', null, null, ['reason' => 'too_many_attempts']);
    }

    /** The password was right and the code is asked: remember which password (and until when) this login waits on. */
    public function handleTwoFactorChallenged(TwoFactorAuthenticationChallenged $event): void
    {
        $user = $this->userOf($event);
        if ($user !== null && request()->hasSession()) {
            PendingLogin::remember(request()->session(), $user);
        }
    }

    public function handleLogout(Logout $event): void
    {
        $user = $event->user;
        $this->audit->record('auth.logout', $user instanceof User ? $user->id : null, $user instanceof User ? $user : null);
    }

    public function handleTwoFactorConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        $this->twoFactorChanged($this->userOf($event), 'user.two_factor_enabled', true);
    }

    public function handleTwoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        $this->twoFactorChanged($this->userOf($event), 'user.two_factor_disabled', false);
    }

    public function handleRecoveryCodesGenerated(RecoveryCodesGenerated $event): void
    {
        $user = $this->userOf($event);
        if ($user !== null) {
            $this->audit->record('user.recovery_codes_generated', $user->id, $user);
        }
    }

    public function handleRecoveryCodeReplaced(RecoveryCodeReplaced $event): void
    {
        $user = $this->userOf($event);
        if ($user !== null) {
            $this->audit->record('auth.recovery_code_used', $user->id, $user);
        }
    }

    public function handleTwoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        $this->audit->record('auth.two_factor_failed', null, $this->userOf($event), ['reason' => 'invalid_code']);
    }

    /** The user of a Fortify event (Fortify types it loosely), when it is one of ours. */
    private function userOf(object $event): ?User
    {
        $user = property_exists($event, 'user') ? $event->user : null;

        return $user instanceof User ? $user : null;
    }

    private function twoFactorChanged(?User $user, string $action, bool $enabled): void
    {
        if ($user === null) {
            return;
        }
        $this->audit->record($action, $user->id, $user);
        $user->notify(new TwoFactorChangedNotification($enabled, now()->toImmutable()));
    }

    /**
     * The user that owns the typed address, if any; the address itself is not kept.
     *
     * @param  array<array-key, mixed>  $credentials
     */
    private function userFor(array $credentials): ?User
    {
        $email = $credentials['email'] ?? null;

        return is_string($email) ? User::query()->where('email', mb_strtolower($email))->first() : null;
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'handleLogin',
            Failed::class => 'handleFailed',
            Lockout::class => 'handleLockout',
            Logout::class => 'handleLogout',
            TwoFactorAuthenticationChallenged::class => 'handleTwoFactorChallenged',
            TwoFactorAuthenticationConfirmed::class => 'handleTwoFactorConfirmed',
            TwoFactorAuthenticationDisabled::class => 'handleTwoFactorDisabled',
            RecoveryCodesGenerated::class => 'handleRecoveryCodesGenerated',
            RecoveryCodeReplaced::class => 'handleRecoveryCodeReplaced',
            TwoFactorAuthenticationFailed::class => 'handleTwoFactorFailed',
        ];
    }
}
