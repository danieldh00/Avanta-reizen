<?php

namespace App\Domains\Traveller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The code by e-mail that unlocks sensitive actions (export, new password) for fifteen minutes. Three codes per hour,
 * five attempts per code.
 */
class TravellerCodeController
{
    public function __construct(private readonly TravellerTokens $tokens, private readonly TravellerSessions $sessions) {}

    /** POST /api/reiziger/code */
    public function send(Request $request): JsonResponse
    {
        $account = TravellerGuard::sessionOf($request)?->account;
        abort_if($account === null, 401);
        $code = $this->tokens->createCode($account);
        if ($code === '') {
            return response()->json(['message' => 'Je hebt het afgelopen uur al drie codes aangevraagd. Probeer het later opnieuw.'], 429);
        }
        $account->notify(new TravellerNotification(TravellerNotification::CODE, $code));

        return response()->json(['message' => 'We hebben een code naar je e-mailadres gestuurd. Hij is tien minuten geldig.']);
    }

    /** POST /api/reiziger/code/controleren {code} */
    public function verify(Request $request): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);
        $session = TravellerGuard::sessionOf($request);
        $account = $session?->account;
        abort_if($session === null || $account === null, 401);

        $result = $this->tokens->checkCode($account, $request->string('code')->value());
        if ($result === 'ok') {
            $this->sessions->stepUp($session);

            return response()->json(['message' => 'De code klopt.', 'step_up_until' => $session->step_up_until?->toIso8601String()]);
        }

        return response()->json(['message' => $result === 'fout'
            ? 'Deze code klopt niet. Controleer hem en probeer het opnieuw.'
            : 'Deze code is verlopen of niet meer geldig. Vraag een nieuwe aan.'], 422);
    }
}
