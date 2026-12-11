<?php

namespace App\Domains\Persons;

use App\Domains\Identity\Permission;
use App\Domains\Identity\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `EnsureGlobalPermission:<right>`: the right for all persons, not only the own departures. A trip
 * leader has the right deelnemers for their own departures only (Role::isTripScoped); until those screens exist
 * (bookings, 2.B3) the person screens answer 403 for them.
 */
final class EnsureGlobalPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->hasGlobalPermission(Permission::from($permission))) {
            abort(403);
        }

        $response = $next($request);
        assert($response instanceof Response);

        return $response;
    }
}
