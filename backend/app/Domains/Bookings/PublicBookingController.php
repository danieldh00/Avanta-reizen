<?php

namespace App\Domains\Bookings;

use App\Domains\Captcha\CaptchaVerifier;
use App\Domains\Persons\ConsentKind;
use App\Domains\Trips\TripDirectory;
use App\Support\PublicForms\IgnoreHoneypot;
use App\Support\PublicForms\VisitorAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /api/public/aanmelden: a booking from the public booking form, posted by the server-rendered site (or a
 * browser). Order of checks: limit per visitor (route), honeypot (route, same answer as success), the fields (422),
 * the trip (404 unknown or not published, 409 departed or full), the captcha (422, or 503 when Google cannot be
 * reached), the ceiling for all visitors (429; counts only stored bookings), then BookingWriter. A second booking of the same
 * person (email and names) for the same trip, such as a double click, is not stored again and gets the same 202
 * without mails, so the answer does not reveal who is booked; the existing booking gets a line in its history. Answers 202 without details, like the
 * honeypot. The mails go through the queue after the transaction (BookingMails).
 */
class PublicBookingController
{
    /** Valid public bookings per hour for all visitors together. */
    public const CEILING_PER_HOUR = 200;

    public const CEILING_KEY = 'public-booking-all';

    public function __invoke(
        PublicBookingRequest $request,
        TripDirectory $trips,
        CaptchaVerifier $captcha,
        BookingWriter $writer,
        BookingMails $mails,
    ): JsonResponse {
        $tripId = $request->text('trip_id');
        $trip = $trips->summariesFor([$tripId])[$tripId] ?? null;
        if ($trip === null || ! $trip['published']) {
            return response()->json(['message' => 'Deze reis bestaat niet (meer).'], 404);
        }
        if ($trip['departure_date'] < now('Europe/Amsterdam')->format('Y-m-d')) {
            return response()->json(['message' => 'Deze reis is al vertrokken.'], 409);
        }
        if ($trip['fully_booked']) {
            return response()->json(['message' => 'Deze reis is volgeboekt.'], 409);
        }

        // The captcha last: only an otherwise valid booking costs a check at Google.
        $verdict = $captcha->verify($request->input('captcha_token'), 'aanmelden', VisitorAddress::of($request));
        if (! $verdict->passed) {
            // The code tells the site that this message is meant for the visitor, unlike other answers with 503.
            return response()->json(['message' => $verdict->message] + ($verdict->unavailable ? ['code' => 'captcha_unavailable'] : []), $verdict->unavailable ? 503 : 422);
        }
        // Checked here, counted only for a stored booking (a small overshoot under concurrency is acceptable).
        if (RateLimiter::tooManyAttempts(self::CEILING_KEY, self::CEILING_PER_HOUR)) {
            return response()->json(['message' => 'Het aanmelden is even erg druk. Probeer het over een uur opnieuw.'], 429);
        }

        $input = $request->bookingInput();
        $payment = $request->text('payment_choice');
        $result = $writer->create($tripId, BookingSource::Form, $input['plain'], $input['blocks'], $input['answers'], $payment,
            $input['consents'], $input['minor'], true, function (Booking $booking): void {
                $booking->events()->create(['from_status' => null, 'to_status' => BookingStatus::New, 'actor_id' => null,
                    'note' => 'Aangemeld via de website']);
            });

        return match ($result['status']) {
            'unknown_trip' => response()->json(['message' => 'Deze reis bestaat niet (meer).'], 404),
            'full' => response()->json(['message' => 'Deze reis is volgeboekt.'], 409),
            'existing' => $this->repeated($result['reference']),
            'created' => $this->created($result['booking'], $trip, $input, $payment, $mails),
        };
    }

    /**
     * @param  array{title: string, code: string|null, departure_date: string, price_cents: int|null, deposit_cents: int|null, extra_costs_cents: int|null}  $trip
     * @param  array{plain: array<string, string>, blocks: array<string, array<string, string>>, answers: array<string, mixed>, consents: list<ConsentKind>, minor: bool}  $input
     */
    private function created(Booking $booking, array $trip, array $input, string $payment, BookingMails $mails): JsonResponse
    {
        RateLimiter::hit(self::CEILING_KEY, 3600);
        $mails->afterPublicBooking($booking, $trip, $input, $payment);

        return response()->json(IgnoreHoneypot::received(), 202);
    }

    /**
     * The same person booked the same trip again: nothing new is stored, but office sees it in the history of the
     * existing booking (the answers may differ, for instance after a correction). The visitor gets the usual answer.
     */
    private function repeated(string $reference): JsonResponse
    {
        Booking::query()->where('reference', $reference)->first()?->events()->create([
            'from_status' => null, 'to_status' => null, 'actor_id' => null,
            'note' => 'Opnieuw aangemeld via de website; niet opnieuw opgeslagen. Neem contact op als de gegevens kunnen afwijken.',
        ]);

        return response()->json(IgnoreHoneypot::received(), 202);
    }
}
