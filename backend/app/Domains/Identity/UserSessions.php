<?php

namespace App\Domains\Identity;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ends the sessions of a user: deletes the session rows (database driver) and replaces the remember token, so an
 * "Ingelogd blijven" cookie stops working too. Used after blocking, a new password and "Overal uitloggen".
 */
class UserSessions
{
    /** Ends every session of the user, except the one with id $keep (the current request, when it stays logged in). */
    public function end(User $user, ?string $keep = null): void
    {
        $user->setRememberToken(Str::random(60));
        $user->save();
        DB::table('sessions')
            ->where('user_id', $user->id)
            ->when($keep !== null, fn ($query) => $query->where('id', '!=', $keep))
            ->delete();
    }
}
