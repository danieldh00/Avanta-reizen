<?php

namespace App\Domains\Traveller;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets only a logged-in traveller through (401 JSON otherwise). It looks the cookie up itself on every request rather
 * than trusting a user the guard remembered; controllers read the session with TravellerGuard::sessionOf. The default
 * guard stays the one of the staff: the session store writes the id of the default guard's user in sessions.user_id,
 * which only knows staff.
 */
final class RequireTraveller
{
    public function __construct(private readonly TravellerGuard $guard) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $account = $this->guard->sessionFor($request)?->account;
        if ($account === null) {
            return response()->json(['message' => 'Je bent niet ingelogd.'], 401);
        }

        return $next($request);
    }
}
