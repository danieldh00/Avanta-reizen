<?php

namespace App\Domains\Identity;

use App\Domains\Audit\AuditLog;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The answer (429) when the limit of the login or the two-factor code is used up, with one audit entry per minute and
 * key: Fortify only reports a lockout with its own limiter, which this app does not use.
 */
final class LockoutResponse
{
    private const REPORT_EVERY_SECONDS = 60;

    public function __construct(private readonly AuditLog $audit) {}

    /** @return Closure(Request, array<array-key, mixed>): JsonResponse */
    public function forLogin(?string $email, string $address): Closure
    {
        return fn (Request $request, array $headers): JsonResponse => $this->answer(
            'login|'.$email.'|'.$address,
            fn (): ?User => $email === null ? null : User::query()->where('email', $email)->first(),
            'too_many_attempts',
            $headers,
        );
    }

    /** @return Closure(Request, array<array-key, mixed>): JsonResponse */
    public function forTwoFactor(?string $userId, string $key): Closure
    {
        return fn (Request $request, array $headers): JsonResponse => $this->answer(
            'two-factor|'.$key,
            fn (): ?User => $userId === null ? null : User::query()->find($userId),
            'too_many_codes',
            $headers,
        );
    }

    /**
     * @param  Closure(): ?User  $user
     * @param  array<array-key, mixed>  $headers
     */
    private function answer(string $key, Closure $user, string $reason, array $headers): JsonResponse
    {
        if (Cache::add('auth-lockout:'.hash('sha256', $key), true, self::REPORT_EVERY_SECONDS)) {
            $this->audit->record('auth.lockout', null, $user(), ['reason' => $reason]);
        }

        return response()->json(['message' => __('Too Many Attempts.')], 429, $headers);
    }
}
