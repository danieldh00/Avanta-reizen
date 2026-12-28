<?php

namespace App\Domains\Payments;

use App\Domains\Bookings\Booking;
use App\Domains\Settings\SettingsService;
use App\Domains\Trips\TripDirectory;
use Illuminate\Support\Facades\DB;

/**
 * The calculated payment position of a few bookings at once, for other domains: the same rules as the payment page of
 * one booking (PaymentSummary), with one query for the lines and one for the payments.
 */
final class PaymentPositions
{
    public function __construct(private readonly SettingsService $settings, private readonly TripDirectory $trips) {}

    /**
     * @param  list<string>  $bookingIds
     * @return array<string, PaymentSummary> per booking id
     */
    public function for(array $bookingIds): array
    {
        if ($bookingIds === []) {
            return [];
        }
        $charges = DB::table('booking_charges')->whereIn('booking_id', $bookingIds)->whereNull('removed_at')->groupBy('booking_id')
            ->selectRaw("booking_id, sum(amount_cents) AS total, coalesce(sum(amount_cents) FILTER (WHERE kind IN ('boekingskosten', 'sgr')), 0) AS fees, coalesce(bool_or(kind NOT IN ('boekingskosten', 'sgr', 'korting')), false) AS priced")
            ->get()->keyBy('booking_id');
        $payments = DB::table('payments')->whereIn('booking_id', $bookingIds)->groupBy('booking_id')
            ->selectRaw('booking_id, sum(amount_cents) AS paid')->get()->keyBy('booking_id');
        $bookings = Booking::query()->whereIn('id', $bookingIds)->get(['id', 'trip_id', 'status', 'payment_choice', 'deposit_cents', 'created_at']);
        $trips = $this->trips->summariesFor(array_values(array_unique($bookings->map(fn (Booking $booking): string => $booking->trip_id)->all())));
        $terms = PaymentSettings::terms($this->settings);
        $today = PaymentLedger::today();

        $positions = [];
        foreach ($bookings as $booking) {
            $lines = $charges->get($booking->id);
            $positions[$booking->id] = PaymentSummary::calculate(
                $booking->status, $booking->payment_choice, $booking->deposit_cents, $booking->created_at, $trips[$booking->trip_id]['departure_date'] ?? null,
                self::cents($lines->total ?? 0), self::cents($lines->fees ?? 0), (bool) ($lines->priced ?? false), self::cents($payments->get($booking->id)->paid ?? 0),
                $terms, $today,
            );
        }

        return $positions;
    }

    private static function cents(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
