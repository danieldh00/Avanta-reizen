<?php

namespace App\Domains\Identity;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * API middleware: a blocked user is out at once. Blocking already ends the sessions and "Ingelogd blijven"; this also
 * covers a login that was waiting for the two-factor code at that moment, and any session that would slip through.
 */
class RejectBlockedUser
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession()) {
            $pending = $request->session()->get('login.id');
            if (is_string($pending) && User::query()->whereKey($pending)->whereNotNull('blocked_at')->exists()) {
                // Fortify then answers as if there is no pending login.
                $request->session()->forget('login.id');
            }
        }
        $user = $request->user();
        if ($user instanceof User && $user->isBlocked()) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
            }

            return response()->json(['message' => __('Unauthenticated.')], 401);
        }

        return $next($request);
    }
}
