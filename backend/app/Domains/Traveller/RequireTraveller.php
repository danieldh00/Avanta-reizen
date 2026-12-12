<?php

namespace App\Domains\Traveller;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets only a logged-in traveller through (401 JSON otherwise) and makes `customer` the guard of the request. It looks
 * the cookie up itself on every request rather than trusting a user the guard remembered.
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
        Auth::shouldUse('customer');
        Auth::guard('customer')->setUser($account);

        return $next($request);
    }
}
