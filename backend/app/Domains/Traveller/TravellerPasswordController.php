<?php

namespace App\Domains\Traveller;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Forgotten password (link by e-mail, the same answer for every address), the new password by that link, and a
 * password change in the account itself (needs the code by e-mail and the current password). Every new password ends
 * the other sessions and sends a security mail.
 */
class TravellerPasswordController
{
    public const SENT_MESSAGE = 'Als dit adres bij ons bekend is, ontvang je binnen enkele minuten een e-mail met een link.';

    public function __construct(
        private readonly TravellerTokens $tokens,
        private readonly TravellerSessions $sessions,
        private readonly AuditLog $audit,
    ) {}

    /** POST /api/reiziger/wachtwoord-vergeten {email} */
    public function forgot(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:200']]);
        $email = mb_strtolower(trim($request->string('email')->value()));
        // The lookup, the token and the mail run after the answer is sent, so the time of the answer is the same for
        // a known and an unknown address (no account enumeration through the response time).
        app()->terminating(function () use ($email): void {
            $account = CustomerAccount::query()->where('email', $email)->first();
            if ($account === null) {
                return;
            }
            $token = $this->tokens->createLink($account, 'herstellen');
            if ($token !== '') {
                $account->notify(new TravellerNotification(TravellerNotification::RESET, $token));
            }
        });

        return response()->json(['message' => self::SENT_MESSAGE]);
    }

    /** POST /api/reiziger/wachtwoord-herstellen {token, password, password_confirmation} */
    public function reset(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string', 'max:200'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [], ['password' => 'wachtwoord']);
        $token = $request->string('token')->value();
        $password = $request->string('password')->value();

        $account = DB::transaction(function () use ($token, $password): ?CustomerAccount {
            $link = $this->tokens->findLink($token, 'herstellen');
            $account = $link === null ? null : CustomerAccount::query()->whereKey($link->account_id)->lockForUpdate()->first();
            if ($account === null) {
                return null;
            }
            // The link came through the mailbox, so the address is confirmed as well.
            $account->forceFill(['password' => $password, 'password_changed_at' => now(), 'verified_at' => $account->verified_at ?? now()])->save();
            $this->tokens->useAll($account, 'herstellen');
            $this->tokens->useAll($account, 'bevestigen');
            $this->sessions->endAll($account);

            return $account;
        });
        if ($account === null) {
            throw ValidationException::withMessages(['password' => 'Deze link is verlopen of al gebruikt. Vraag een nieuwe aan.']);
        }
        $this->audit->record('traveller.password_reset', $account->id);
        $account->notify(new TravellerNotification(TravellerNotification::PASSWORD_CHANGED));

        return response()->json(['message' => 'Je nieuwe wachtwoord is ingesteld. Je kunt nu inloggen.']);
    }

    /** PUT /api/reiziger/wachtwoord {current_password, password, password_confirmation}: after the code. */
    public function change(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'max:200'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::defaults()],
        ], ['password.different' => 'Kies een ander wachtwoord dan het huidige.'], ['current_password' => 'huidig wachtwoord', 'password' => 'nieuw wachtwoord']);
        $session = TravellerGuard::sessionOf($request);
        $account = $session?->account;
        abort_if($session === null || $account === null, 401);
        if (! Hash::check($request->string('current_password')->value(), $account->password)) {
            throw ValidationException::withMessages(['current_password' => 'Het huidige wachtwoord klopt niet.']);
        }

        $account->forceFill(['password' => $request->string('password')->value(), 'password_changed_at' => now()])->save();
        $this->sessions->endAll($account, $session->id);
        $this->audit->record('traveller.password_changed', $account->id);
        $account->notify(new TravellerNotification(TravellerNotification::PASSWORD_CHANGED));

        return response()->json(['message' => 'Je wachtwoord is gewijzigd. Op andere apparaten ben je uitgelogd.']);
    }
}
