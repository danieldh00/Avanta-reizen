<?php

namespace App\Domains\Identity;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The `guest` middleware of this API: someone who is already logged in (in another tab) gets a clear 409 on the login.
 * Laravel's own version redirects to a page, which a JSON client cannot follow.
 */
final class RejectAuthenticated
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        foreach ($guards === [] ? [null] : $guards as $guard) {
            if (Auth::guard($guard)->check()) {
                return response()->json(['message' => 'Je bent al ingelogd.'], 409);
            }
        }

        return $next($request);
    }
}
