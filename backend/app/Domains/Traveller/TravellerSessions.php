<?php

namespace App\Domains\Traveller;

use Illuminate\Support\Str;

/**
 * Sessions of travellers: a random token in a cookie, only its SHA-256 in the database. A session ends after eight
 * hours without activity and after seven days at the latest. A new password ends all the other sessions.
 */
final class TravellerSessions
{
    public const COOKIE = 'avanta_reiziger';

    public const IDLE_HOURS = 8;

    public const MAX_DAYS = 7;

    /** `last_seen_at` is touched at most once per this many seconds. */
    private const TOUCH_SECONDS = 60;

    /**
     * Starts a session; the token goes into the cookie, the caller sets it.
     *
     * @return array{token: string, max_age_seconds: int}
     */
    public function start(CustomerAccount $account): array
    {
        CustomerSession::query()->where('expires_at', '<', now())->delete();
        $token = Str::random(43);
        $session = new CustomerSession;
        $session->token_hash = TravellerTokens::hash($token);
        $session->account_id = $account->id;
        $session->expires_at = now()->addDays(self::MAX_DAYS)->toImmutable();
        $session->last_seen_at = now()->toImmutable();
        $session->save();
        $account->forceFill(['last_login_at' => now()])->save();

        return ['token' => $token, 'max_age_seconds' => self::MAX_DAYS * 86400];
    }

    /**
     * The live session behind a cookie token, with its confirmed account; null when it is unknown, expired, idle too
     * long or the account is not confirmed.
     */
    public function load(mixed $token): ?CustomerSession
    {
        if (! is_string($token) || ! TravellerTokens::shapeOk($token)) {
            return null;
        }
        $session = CustomerSession::query()->with('account')->where('token_hash', TravellerTokens::hash($token))
            ->where('expires_at', '>', now())->where('last_seen_at', '>', now()->subHours(self::IDLE_HOURS))->first();
        if ($session === null || $session->account === null || ! $session->account->isVerified()) {
            return null;
        }
        if ($session->last_seen_at->lt(now()->subSeconds(self::TOUCH_SECONDS))) {
            $session->last_seen_at = now()->toImmutable();
            $session->save();
        }

        return $session;
    }

    /** Unlocks the sensitive actions for fifteen minutes. */
    public function stepUp(CustomerSession $session): void
    {
        $session->step_up_until = now()->addMinutes(TravellerTokens::STEP_UP_MINUTES)->toImmutable();
        $session->save();
    }

    public function end(CustomerSession $session): void
    {
        $session->delete();
    }

    /** Ends every session of the account, except the one with id `$keep`. */
    public function endAll(CustomerAccount $account, ?string $keep = null): void
    {
        CustomerSession::query()->where('account_id', $account->id)
            ->when($keep !== null, fn ($query) => $query->where('id', '!=', $keep))->delete();
    }
}
