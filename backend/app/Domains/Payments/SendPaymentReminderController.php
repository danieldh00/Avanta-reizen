<?php

namespace App\Domains\Payments;

use App\Domains\Bookings\Booking;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/betalingen/{booking}/herinnering: office sends a payment reminder for the open term by hand. Not twice
 * within ten minutes for the same term; the answer is the refreshed payment page.
 */
class SendPaymentReminderController
{
    private const MESSAGES = [
        'geen-mailserver' => [422, 'Er is geen mailserver ingesteld (Instellingen > E-mail), dus er kan geen herinnering worden verstuurd.'],
        'geannuleerd' => [409, 'Voor een geannuleerde aanmelding wordt geen herinnering gestuurd.'],
        'geen-adres' => [409, 'Deze aanmelding heeft geen bruikbaar e-mailadres (of is geanonimiseerd).'],
        'onbekend' => [409, 'De reissom van deze aanmelding is nog niet bekend. Voeg die eerst toe bij Bedragen.'],
        'niets-open' => [409, 'Er staat niets open bij deze aanmelding.'],
        'controleren' => [409, 'De status en de betalingen van deze aanmelding spreken elkaar tegen. Controleer ze eerst.'],
        'te-snel' => [429, 'Er is net al een herinnering voor deze termijn verstuurd. Probeer het over een paar minuten opnieuw.'],
    ];

    public function __invoke(Request $request, Booking $booking, PaymentReminders $reminders, PaymentPresenter $presenter): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $outcome = $reminders->send($booking->id, 'handmatig', $user->id);
        if ($outcome !== 'ok') {
            [$status, $message] = self::MESSAGES[$outcome];

            return response()->json(['message' => $message], $status);
        }

        return response()->json(['data' => $presenter->detail($booking->refresh())], 201);
    }
}
