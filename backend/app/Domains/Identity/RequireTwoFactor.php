<?php

namespace App\Domains\Identity;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API middleware: a logged-in user who must use two-factor authentication but has not set it up only reaches what is
 * needed to set it up (the current user, Fortify's routes under /api/auth, and Mijn account). Everything else answers
 * 403 with code `two_factor_required`, so the rule holds on the server and not only in the SPA.
 */
class RequireTwoFactor
{
    /** Paths that stay reachable without two-factor authentication. */
    private const ALLOWED = ['api/user', 'api/auth/*', 'api/account', 'api/account/*'];

    public function __construct(private readonly TwoFactorRequirement $requirement) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && ! $request->is(...self::ALLOWED) && $this->requirement->missingFor($user)) {
            return response()->json([
                'message' => 'Stel eerst tweestapsverificatie in onder Mijn account.',
                'code' => 'two_factor_required',
            ], 403);
        }

        return $next($request);
    }
}
