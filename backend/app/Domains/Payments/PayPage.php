<?php

namespace App\Domains\Payments;

use App\Domains\Bookings\Booking;
use App\Domains\Trips\TripDirectory;

/**
 * What the public payment page shows for a payment link: reference, trip, term, amount and due date. Never a name or
 * address. A cancelled or anonymised booking shows only the message: no trip, no amount that reads as a debt. A wrong
 * link gives null (the controller answers 404 without saying why).
 */
final class PayPage
{
    public const MESSAGES = [
        'uit' => 'Online betalen is op dit moment niet beschikbaar. Maak het bedrag over zoals in de bevestiging staat.',
        'geannuleerd' => 'Voor deze aanmelding kan niet (meer) online betaald worden. Neem bij vragen contact met ons op.',
        'onbekend' => 'Het bedrag voor deze aanmelding is nog niet vastgesteld. Je ontvangt het van ons.',
        'niets-open' => 'Er staat voor deze aanmelding niets open. Dank je wel!',
        'bezig' => 'Er is al een betaling voor deze aanmelding in behandeling. Wacht even af en kijk hier over een paar minuten opnieuw.',
        'mislukt' => 'Het betaalscherm kon niet worden geopend. Probeer het over een paar minuten opnieuw, of maak het bedrag over.',
    ];

    public function __construct(
        private readonly PayLink $links,
        private readonly OnlinePayments $online,
        private readonly TripDirectory $trips,
    ) {}

    public function bookingFor(string $link): ?Booking
    {
        $id = $this->links->bookingIdFrom($link);

        return $id === null ? null : Booking::query()->find($id);
    }

    /**
     * @return array{reference: string, trip_title: string, departure_date: string|null, kind: string, kind_label: string, amount_cents: int, due_on: string|null, can_pay: bool, message: string}
     */
    public function describe(Booking $booking): array
    {
        $state = $this->online->stateOf($booking);
        $blocked = $this->online->blockedReason($state);
        if ($blocked === 'geannuleerd') {
            return ['reference' => $booking->reference, 'trip_title' => '', 'departure_date' => null, 'kind' => '', 'kind_label' => '',
                'amount_cents' => 0, 'due_on' => null, 'can_pay' => false, 'message' => self::MESSAGES['geannuleerd']];
        }
        $enabled = $this->online->enabled();
        $trip = $this->trips->summariesFor([$booking->trip_id])[$booking->trip_id] ?? null;
        $message = $blocked !== '' ? PayPage::MESSAGES[$blocked] : ($enabled ? '' : PayPage::MESSAGES['uit']);
        $due = $state['kind'] === 'aanbetaling' ? $state['summary']->depositDueOn : $state['summary']->balanceDueOn;

        return [
            'reference' => $booking->reference,
            'trip_title' => $trip['title'] ?? '',
            'departure_date' => $trip['departure_date'] ?? null,
            'kind' => $state['kind'],
            'kind_label' => ucfirst($state['label']),
            'amount_cents' => $state['amount_cents'],
            'due_on' => $state['kind'] === '' ? null : $due,
            'can_pay' => $blocked === '' && $enabled,
            'message' => $message,
        ];
    }
}
