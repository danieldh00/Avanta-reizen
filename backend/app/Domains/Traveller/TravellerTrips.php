<?php

namespace App\Domains\Traveller;

use App\Domains\Bookings\BookingDirectory;
use App\Domains\Bookings\BookingStatus;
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
    ) {}

    /**
     * @return list<array{reference: string, trip_title: string, trip_code: string|null, trip_path: string|null, departure_date: string|null, status: string, status_label: string, payment: string, payment_choice: string, price_cents: int|null, booked_at: string}>
     */
    public function of(CustomerAccount $account): array
    {
        $bookings = $this->bookings->forPersons($this->persons->idsWithEmail($account->email), self::MAX);
        $trips = $this->trips->summariesFor(array_values(array_unique(array_column($bookings, 'trip_id'))));
        $rows = array_map(function (array $booking) use ($trips): array {
            $trip = $trips[$booking['trip_id']] ?? null;

            return [
                'reference' => $booking['reference'],
                'trip_title' => $trip['title'] ?? 'Reis',
                'trip_code' => $trip['code'] ?? null,
                'trip_path' => $trip !== null && $trip['published'] ? '/reis/'.$trip['slug'].'/' : null,
                'departure_date' => $trip['departure_date'] ?? null,
                'status' => $booking['status']->value,
                'status_label' => $booking['status']->label(),
                'payment' => $this->paymentState($booking['status']),
                'payment_choice' => $booking['payment_choice'] === 'totaal' ? 'Totaalbedrag' : 'Aanbetaling',
                'price_cents' => $booking['price_cents'],
                'booked_at' => CarbonImmutable::instance($booking['created_at'])->toIso8601String(),
            ];
        }, $bookings);
        // Latest departure first; a booking without a trip date at the end.
        usort($rows, fn (array $left, array $right): int => [$right['departure_date'] ?? '', $right['booked_at']] <=> [$left['departure_date'] ?? '', $left['booked_at']]);

        return $rows;
    }

    private function paymentState(BookingStatus $status): string
    {
        return match ($status) {
            BookingStatus::Paid => 'Betaald',
            BookingStatus::DepositPaid => 'Aanbetaling ontvangen, restant nog te betalen',
            BookingStatus::Cancelled => '',
            default => 'Nog te betalen',
        };
    }
}
