<?php

namespace App\Domains\Traveller;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sensitive actions (export, new password) need a code by e-mail checked in the last fifteen minutes: a leaked
 * password alone is never enough. Answers 403 with `step_up: true` so the screen asks for the code.
 */
final class RequireStepUp
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! (TravellerGuard::sessionOf($request)?->hasStepUp() ?? false)) {
            return response()->json(['message' => 'Bevestig eerst met de code die we je per e-mail sturen.', 'step_up' => true], 403);
        }

        return $next($request);
    }
}
