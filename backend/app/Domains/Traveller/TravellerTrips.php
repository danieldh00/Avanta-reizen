<?php

namespace App\Domains\Traveller;

use App\Domains\Bookings\BookingDirectory;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Payments\PaymentPositions;
use App\Domains\Payments\PaymentState;
use App\Domains\Payments\PaymentSummary;
use App\Domains\Persons\PersonDirectory;
use App\Domains\Trips\TripDirectory;
use Carbon\CarbonImmutable;

/**
 * "Mijn reizen": the bookings with the e-mail address of the account, with what the traveller may see of them: trip,
 * departure, reference, status and payment state. Never a name, address or phone number from a booking (the form does
 * not confirm the address, so a booking with this address can be someone else's), and never special data.
 */
final class TravellerTrips
{
    /** Most bookings shown and exported (far above what one traveller has). */
    public const MAX = 500;

    public function __construct(
        private readonly PersonDirectory $persons,
        private readonly BookingDirectory $bookings,
        private readonly TripDirectory $trips,
        private readonly PaymentPositions $payments,
    ) {}

    /**
     * @return list<array{reference: string, trip_title: string, trip_code: string|null, trip_path: string|null, departure_date: string|null, status: string, status_label: string, payment: string, payment_choice: string, price_cents: int|null, total_cents: int|null, paid_cents: int|null, balance_cents: int|null, booked_at: string}>
     */
    public function of(CustomerAccount $account): array
    {
        $bookings = $this->bookings->forPersons($this->persons->idsWithEmail($account->email), self::MAX);
        $trips = $this->trips->summariesFor(array_values(array_unique(array_column($bookings, 'trip_id'))));
        $positions = $this->payments->for(array_column($bookings, 'id'));
        $rows = array_map(function (array $booking) use ($trips, $positions): array {
            $trip = $trips[$booking['trip_id']] ?? null;
            // A cancelled booking shows no amounts: what is due or paid back then is for the office to tell.
            $position = $booking['status'] === BookingStatus::Cancelled ? null : ($positions[$booking['id']] ?? null);
            // Without a price only the booking fee is known; that is not what the traveller has to pay.
            $position = $position?->priced === true ? $position : null;

            return [
                'reference' => $booking['reference'],
                'trip_title' => $trip['title'] ?? 'Reis',
                'trip_code' => $trip['code'] ?? null,
                'trip_path' => $trip !== null && $trip['published'] ? '/reis/'.$trip['slug'].'/' : null,
                'departure_date' => $trip['departure_date'] ?? null,
                'status' => $booking['status']->value,
                'status_label' => $booking['status']->label(),
                'payment' => $this->paymentLabel($position),
                'payment_choice' => $booking['payment_choice'] === 'totaal' ? 'Totaalbedrag' : 'Aanbetaling',
                'price_cents' => $booking['price_cents'],
                'total_cents' => $position?->totalCents,
                'paid_cents' => $position?->paidCents,
                'balance_cents' => $position?->balanceCents(),
                'booked_at' => CarbonImmutable::instance($booking['created_at'])->toIso8601String(),
            ];
        }, $bookings);
        // Latest departure first; a booking without a trip date at the end.
        usort($rows, fn (array $left, array $right): int => [$right['departure_date'] ?? '', $right['booked_at']] <=> [$left['departure_date'] ?? '', $left['booked_at']]);

        return $rows;
    }

    /** The words for the traveller; "Te betalen" and "Betaald" follow the lines and payments, not the booking status. */
    private function paymentLabel(?PaymentSummary $position): string
    {
        return match ($position?->state) {
            PaymentState::Paid => 'Betaald',
            PaymentState::Overpaid => 'Betaald, we hebben te veel ontvangen',
            PaymentState::DepositPaid => 'Aanbetaling ontvangen, restant nog te betalen',
            PaymentState::Open => $position->paidCents > 0 ? 'Deels betaald' : 'Nog te betalen',
            PaymentState::Nothing, null => '',
        };
    }
}
