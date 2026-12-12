<?php

namespace App\Domains\Traveller;

use App\Domains\Audit\AuditLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Register, confirm, log in and out of the traveller account. Register always gives the same answer, so it reveals no
 * accounts: a new address gets a link, an unconfirmed one a new link (the account stays as it is), a confirmed one a
 * mail without a link. A link alone confirms nothing: the password is needed too, as the mailbox alone is not enough.
 */
class TravellerAuthController
{
    public const SENT_MESSAGE = 'Als het e-mailadres klopt, ontvang je binnen enkele minuten een e-mail met een link om je account te bevestigen.';

    private const BAD_LOGIN = 'Deze combinatie van e-mailadres en wachtwoord klopt niet, of het account is nog niet bevestigd.';

    /** Confirmation mails for all visitors together per hour. */
    private const CEILING_PER_HOUR = 300;

    public function __construct(
        private readonly TravellerTokens $tokens,
        private readonly TravellerSessions $sessions,
        private readonly AuditLog $audit,
    ) {}

    /** POST /api/reiziger/registreren {email, password, password_confirmation} */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:200'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [], ['email' => 'e-mailadres', 'password' => 'wachtwoord']);
        $email = mb_strtolower(trim($request->string('email')->value()));
        $password = $request->string('password')->value();
        $answer = response()->json(['message' => self::SENT_MESSAGE]);
        if (! RateLimiter::attempt('traveller-register-all', self::CEILING_PER_HOUR, fn (): bool => true, 3600)) {
            return response()->json(['message' => 'Registreren is even erg druk. Probeer het over een uur opnieuw.'], 429);
        }

        $account = CustomerAccount::query()->where('email', $email)->first();
        if ($account !== null) {
            // The same hashing work as for a new account, so the response time does not show whether the address is known.
            Hash::make($password);
        }
        if ($account === null) {
            try {
                $account = CustomerAccount::query()->create(['email' => $email, 'password' => $password]);
            } catch (UniqueConstraintViolationException) {
                return $answer; // Registered a moment ago by another request: act as if it worked, no mail.
            }
            $this->mail($account, $this->tokens->createLink($account, 'bevestigen'), TravellerNotification::CONFIRM, false);
        } elseif (! $account->isVerified()) {
            $this->mail($account, $this->tokens->createLink($account, 'bevestigen'), TravellerNotification::CONFIRM, true);
        } else {
            $this->mail($account, $this->tokens->createLink($account, 'melding'), TravellerNotification::EXISTS, false);
        }

        return $answer;
    }

    /** POST /api/reiziger/bevestigen {token, password}: confirms the address and logs in. */
    public function confirm(Request $request): JsonResponse
    {
        $request->validate(['token' => ['required', 'string', 'max:200'], 'password' => ['required', 'string', 'max:200']]);
        $token = $request->string('token')->value();
        $password = $request->string('password')->value();

        $outcome = DB::transaction(function () use ($token, $password): ?CustomerAccount {
            $link = $this->tokens->findLink($token, 'bevestigen');
            $account = $link === null ? null : CustomerAccount::query()->whereKey($link->account_id)->lockForUpdate()->first();
            if ($account === null || ! Hash::check($password, $account->password)) {
                return null;
            }
            $account->forceFill(['verified_at' => $account->verified_at ?? now()])->save();
            $this->tokens->useAll($account, 'bevestigen');

            return $account;
        });
        if ($outcome === null) {
            throw ValidationException::withMessages(['password' => 'Deze link is verlopen of het wachtwoord klopt niet.']);
        }
        $this->audit->record('traveller.confirmed', $outcome->id);

        return $this->loggedIn($request, $outcome, 'Je account is bevestigd.');
    }

    /** POST /api/reiziger/inloggen {email, password} */
    public function login(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'string', 'max:200'], 'password' => ['required', 'string', 'max:200']]);
        $account = CustomerAccount::query()->where('email', mb_strtolower(trim($request->string('email')->value())))->first();
        // An unknown address costs the same time as a known one.
        $passwordOk = Hash::check($request->string('password')->value(), $account === null ? $this->dummyHash() : $account->password);
        if ($account === null || ! $passwordOk || ! $account->isVerified()) {
            throw ValidationException::withMessages(['email' => self::BAD_LOGIN]);
        }

        return $this->loggedIn($request, $account, 'Je bent ingelogd.');
    }

    /** POST /api/reiziger/uitloggen */
    public function logout(Request $request): JsonResponse
    {
        $session = TravellerGuard::sessionOf($request);
        if ($session !== null) {
            $this->sessions->end($session);
        }

        return response()->json(['message' => 'Je bent uitgelogd.'])->withCookie($this->cookie('', 0, $request));
    }

    /** GET /api/reiziger/ik */
    public function me(Request $request): JsonResponse
    {
        $session = TravellerGuard::sessionOf($request);
        $account = $session?->account;
        abort_if($session === null || $account === null, 401);

        return response()->json([
            'email' => $account->email,
            'created_at' => $account->created_at->toIso8601String(),
            'step_up_until' => $session->hasStepUp() ? $session->step_up_until?->toIso8601String() : null,
        ]);
    }

    private function loggedIn(Request $request, CustomerAccount $account, string $message): JsonResponse
    {
        $session = $this->sessions->start($account);

        return response()->json(['message' => $message, 'email' => $account->email])
            ->withCookie($this->cookie($session['token'], $session['max_age_seconds'], $request));
    }

    private function mail(CustomerAccount $account, string $token, string $kind, bool $repeat): void
    {
        // An empty token means the limit of this hour is reached: no mail, the same answer.
        if ($token !== '') {
            $account->notify(new TravellerNotification($kind, $kind === TravellerNotification::EXISTS ? '' : $token, $repeat));
        }
    }

    public function cookie(string $token, int $maxAgeSeconds, Request $request): Cookie
    {
        return new Cookie(TravellerSessions::COOKIE, $token, $maxAgeSeconds === 0 ? 1 : time() + $maxAgeSeconds, '/', null,
            $request->isSecure(), true, false, Cookie::SAMESITE_LAX);
    }

    private function dummyHash(): string
    {
        static $hash = null;
        if (! is_string($hash)) {
            $hash = Hash::make('timing-equaliser');
        }

        return $hash;
    }
}
