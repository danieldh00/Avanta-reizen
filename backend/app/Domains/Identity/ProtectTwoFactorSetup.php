<?php

namespace App\Domains\Identity;

use App\Domains\Audit\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Around the two-factor routes of Fortify. With confirmed two-factor authentication the secret and its QR code are
 * never shown again and cannot be replaced: Fortify would answer them, so a session left open could copy the second
 * factor or throw it away without a trace. Switching it off first is audited and mailed. Showing the recovery codes is
 * allowed and gets its audit entry here.
 */
final class ProtectTwoFactorSetup
{
    private const SETUP_ROUTES = ['two-factor.enable', 'two-factor.qr-code', 'two-factor.secret-key'];

    public function __construct(private readonly AuditLog $audit) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->hasTwoFactor()) {
            return $next($request);
        }
        if ($request->routeIs(...self::SETUP_ROUTES)) {
            return response()->json(['message' => 'Tweestapsverificatie staat al aan. Zet het eerst uit om het opnieuw in te stellen.'], 409);
        }
        $response = $next($request);
        if ($request->routeIs('two-factor.recovery-codes') && $response->isSuccessful()) {
            $this->audit->record('user.recovery_codes_viewed', $user->id, $user);
        }

        return $response;
    }
}
