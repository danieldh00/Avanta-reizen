<?php

namespace App\Domains\Contact;

use App\Domains\Captcha\CaptchaVerifier;
use App\Domains\Mail\MailServer;
use App\Domains\Mail\MailText;
use App\Domains\Settings\SettingsService;
use App\Domains\Trips\TripDirectory;
use App\Support\PublicForms\IgnoreHoneypot;
use App\Support\PublicForms\VisitorAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /api/public/contact: a message from the contact form of the public site. Order of checks: limit per visitor
 * (route), honeypot (route, same answer as success), the fields (422), the captcha (422, or 503 when Google cannot be
 * reached), then the ceiling for all visitors (429; counts only messages that got this far, so invalid requests
 * cannot use it up). The trip the visitor came from is only kept when it is published. Then a
 * notice to office through the queue (Instellingen > E-mail > Meldingen). Answers 202 without details.
 */
class PublicContactController
{
    /** Valid messages per hour for all visitors together. */
    public const CEILING_PER_HOUR = 300;

    public const CEILING_KEY = 'public-contact-all';

    public function __invoke(PublicContactRequest $request, CaptchaVerifier $captcha, TripDirectory $trips, SettingsService $settings): JsonResponse
    {
        $verdict = $captcha->verify($request->input('captcha_token'), 'contact', VisitorAddress::of($request));
        if (! $verdict->passed) {
            // The code tells the site that this message is meant for the visitor, unlike other answers with 503.
            return response()->json(['message' => $verdict->message] + ($verdict->unavailable ? ['code' => 'captcha_unavailable'] : []), $verdict->unavailable ? 503 : 422);
        }
        if (! RateLimiter::attempt(self::CEILING_KEY, self::CEILING_PER_HOUR, fn (): bool => true, 3600)) {
            return response()->json(['message' => 'Het contactformulier is even erg druk. Probeer het over een uur opnieuw.'], 429);
        }

        $tripId = $request->text('trip_id');
        $trip = $tripId === '' ? null : ($trips->summariesFor([$tripId])[$tripId] ?? null);
        if ($trip !== null && ! $trip['published']) {
            $trip = null;
        }
        $message = ContactMessage::query()->create([
            'name' => $request->text('name'),
            'email' => mb_strtolower($request->text('email')),
            'phone' => $request->text('phone'),
            'subject' => $request->text('subject'),
            'message' => $request->text('message'),
            'trip_id' => $trip['id'] ?? null,
            'consent_at' => now(),
        ]);

        $office = trim((string) $settings->get('notify_email'));
        if ($office !== '' && $settings->get('notify_contact') === true && MailServer::fromSettings($settings)->isConfigured()) {
            Notification::route('mail', $office)->notify(new ContactMessageNotification(
                MailText::subject($message->subject !== '' ? $message->subject : $message->name),
                $message->email,
                [['Naam', $message->name], ['E-mail', $message->email], ['Telefoon', $message->phone], ['Onderwerp', $message->subject], ['Reis', $trip['title'] ?? '']],
                $message->message,
            ));
        }

        return response()->json(IgnoreHoneypot::received(), 202);
    }
}
