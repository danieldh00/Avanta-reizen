<?php

namespace App\Domains\Payments;

use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Persons\PersonDirectory;
use App\Domains\Settings\SettingsService;
use App\Domains\Trips\TripDirectory;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-import-type SummaryArray from PaymentSummary
 *
 * @phpstan-type OverviewRow array{id: string, reference: string, status: string, status_label: string, person_name: string, trip: array{id: string, title: string, code: string|null, departure_date: string}|null, summary: SummaryArray}
 *
 * The payment overview over many bookings: one query for the totals per booking, then the same calculation as the page
 * of one booking (PaymentSummary). Views: open (still to pay), te-laat (a deadline passed), teveel (paid too much),
 * alles. Cancelled bookings only appear in teveel and alles. At most MAX_ROWS bookings are read; `truncated` says
 * when there were more, so a screen or an export never shows a silently cut list as complete.
 */
final class PaymentOverview
{
    public const VIEWS = ['open' => 'Nog te betalen', 'te-laat' => 'Te laat', 'teveel' => 'Te veel betaald', 'alles' => 'Alle aanmeldingen'];

    public const MAX_ROWS = 5000;

    /** For "te-laat" the deadline is only known after the calculation: read more rows first, then filter. */
    private const LATE_PRESELECT_FACTOR = 4;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly TripDirectory $trips,
        private readonly PersonDirectory $persons,
    ) {}

    /**
     * @return array{rows: list<OverviewRow>, truncated: bool, outstanding_cents: int}
     */
    public function load(string $view, ?string $tripId, int $maxRows = self::MAX_ROWS): array
    {
        $view = array_key_exists($view, self::VIEWS) ? $view : 'open';
        $withCancelled = $view === 'teveel' || $view === 'alles';
        $limit = $view === 'te-laat' ? $maxRows * self::LATE_PRESELECT_FACTOR : $maxRows;

        $charges = DB::table('booking_charges')->whereNull('removed_at')->groupBy('booking_id')
            ->selectRaw("booking_id, sum(amount_cents) AS total, coalesce(sum(amount_cents) FILTER (WHERE kind IN ('boekingskosten', 'sgr')), 0) AS fees");
        $paid = DB::table('payments')->groupBy('booking_id')->selectRaw('booking_id, sum(amount_cents) AS paid');

        $query = Booking::query()
            ->leftJoinSub($charges, 'c', 'c.booking_id', '=', 'bookings.id')
            ->leftJoinSub($paid, 'p', 'p.booking_id', '=', 'bookings.id')
            ->whereNull('bookings.anonymized_at')
            ->select(['bookings.id', 'bookings.reference', 'bookings.trip_id', 'bookings.person_id', 'bookings.status', 'bookings.payment_choice', 'bookings.deposit_cents', 'bookings.created_at'])
            ->selectRaw('coalesce(c.total, 0) AS total, coalesce(c.fees, 0) AS fees, coalesce(p.paid, 0) AS paid');
        if ($tripId !== null) {
            $query->where('bookings.trip_id', $tripId);
        }
        if (! $withCancelled) {
            $query->where('bookings.status', '!=', BookingStatus::Cancelled->value);
        }
        match ($view) {
            'teveel' => $query->whereRaw('coalesce(c.total, 0) < coalesce(p.paid, 0)'),
            'open', 'te-laat' => $query->whereRaw('coalesce(c.total, 0) > coalesce(p.paid, 0)'),
            default => null,
        };
        $found = $query->orderBy('bookings.created_at')->orderBy('bookings.id')->limit($limit + 1)->get();
        $truncated = $found->count() > $limit;

        $trips = $this->trips->summariesFor(array_values(array_unique($found->map(fn (Booking $booking): string => $booking->trip_id)->all())));
        $persons = $this->persons->summariesFor(array_values(array_unique($found->map(fn (Booking $booking): string => $booking->person_id)->all())));
        $terms = PaymentSettings::terms($this->settings);
        $today = PaymentLedger::today();

        $rows = [];
        foreach ($found->take($limit) as $booking) {
            $trip = $trips[$booking->trip_id] ?? null;
            $summary = PaymentSummary::calculate(
                $booking->status, $booking->payment_choice, $booking->deposit_cents, $booking->created_at, $trip['departure_date'] ?? null,
                self::cents($booking->getAttribute('total')), self::cents($booking->getAttribute('fees')), self::cents($booking->getAttribute('paid')),
                $terms, $today,
            );
            if ($view === 'te-laat' && $summary->overdue === '') {
                continue;
            }
            $rows[] = [
                'id' => $booking->id,
                'reference' => $booking->reference,
                'status' => $booking->status->value,
                'status_label' => $booking->status->label(),
                'person_name' => $persons[$booking->person_id]['name'] ?? '',
                'trip' => $trip === null ? null : ['id' => $trip['id'], 'title' => $trip['title'], 'code' => $trip['code'], 'departure_date' => $trip['departure_date']],
                'summary' => $summary->toArray(),
            ];
        }
        usort($rows, fn (array $left, array $right): int => self::sortKey($left) <=> self::sortKey($right));
        if ($view === 'te-laat' && count($rows) > $maxRows) {
            $rows = array_slice($rows, 0, $maxRows);
            $truncated = true;
        }
        $outstanding = array_sum(array_map(fn (array $row): int => max($row['summary']['balance_cents'], 0), $rows));

        return ['rows' => $rows, 'truncated' => $truncated, 'outstanding_cents' => $outstanding];
    }

    /** A sum from the query (a string from PostgreSQL) as whole cents. */
    private static function cents(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * @param  OverviewRow  $row
     * @return list<string>
     */
    private static function sortKey(array $row): array
    {
        return [$row['trip']['departure_date'] ?? '9999-12-31', $row['trip']['title'] ?? '', $row['person_name'], $row['reference']];
    }
}
