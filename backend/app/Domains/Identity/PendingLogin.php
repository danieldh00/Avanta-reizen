<?php

namespace App\Domains\Identity;

use Illuminate\Contracts\Session\Session;

/**
 * A login that passed the password and waits for the two-factor code (Fortify keeps the user's id in `login.id`).
 * Fortify never looks at it again, so without this a login started with an old password could still be finished after
 * the password was changed or "Overal uitloggen" was used. The session therefore also holds a fingerprint of the
 * password and the remember token (both change on those actions) and an end time.
 */
final class PendingLogin
{
    public const VALID_MINUTES = 10;

    public static function remember(Session $session, User $user): void
    {
        $session->put('login.fingerprint', self::fingerprint($user));
        $session->put('login.expires', now()->addMinutes(self::VALID_MINUTES)->getTimestamp());
    }

    /** Forgets the pending login when it is too old, the user is blocked or gone, or the credentials changed. */
    public static function dropWhenStale(Session $session): void
    {
        $id = $session->get('login.id');
        if ($id === null) {
            return;
        }
        $expires = $session->get('login.expires');
        $fingerprint = $session->get('login.fingerprint');
        $user = is_string($id) ? User::query()->find($id) : null;
        $valid = $user !== null && ! $user->isBlocked()
            && is_int($expires) && $expires >= now()->getTimestamp()
            && is_string($fingerprint) && hash_equals(self::fingerprint($user), $fingerprint);
        if (! $valid) {
            $session->forget('login');
        }
    }

    private static function fingerprint(User $user): string
    {
        return hash_hmac('sha256', $user->password.'|'.$user->getRememberToken(), config()->string('app.key'));
    }
}
