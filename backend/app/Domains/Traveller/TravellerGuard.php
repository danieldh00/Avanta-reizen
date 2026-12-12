<?php

namespace App\Domains\Traveller;

use Illuminate\Http\Request;

/**
 * The request guard `customer`: finds the traveller by the cookie. The session of the request is kept on the request
 * (attribute `traveller_session`) for the step-up check and the logout, so the cookie is looked up once per request.
 */
final class TravellerGuard
{
    public const ATTRIBUTE = 'traveller_session';

    public function __construct(private readonly TravellerSessions $sessions) {}

    public function __invoke(Request $request): ?CustomerAccount
    {
        return $this->sessionFor($request)?->account;
    }

    public function sessionFor(Request $request): ?CustomerSession
    {
        if (! $request->attributes->has(self::ATTRIBUTE)) {
            $request->attributes->set(self::ATTRIBUTE, $this->sessions->load($request->cookie(TravellerSessions::COOKIE)));
        }
        $session = $request->attributes->get(self::ATTRIBUTE);

        return $session instanceof CustomerSession ? $session : null;
    }

    /** The session of the request, as found by `RequireTraveller` (null on a request that did not pass it). */
    public static function sessionOf(Request $request): ?CustomerSession
    {
        $session = $request->attributes->get(self::ATTRIBUTE);

        return $session instanceof CustomerSession ? $session : null;
    }
}
