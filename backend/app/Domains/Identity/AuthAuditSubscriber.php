<?php

namespace App\Domains\Identity;

use App\Domains\Audit\AuditLog;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;

/**
 * Records logins, failed attempts, lockouts and logouts in the audit log. A failed attempt never stores the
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

    public function handleLogout(Logout $event): void
    {
        $user = $event->user;
        $this->audit->record('auth.logout', $user instanceof User ? $user->id : null, $user instanceof User ? $user : null);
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
        ];
    }
}
