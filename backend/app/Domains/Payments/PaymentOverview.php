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
 * @phpstan-type TripSummary array{id: string, title: string, code: string|null, departure_date: string, ...}
 * @phpstan-type OverviewRow array{id: string, reference: string, status: string, status_label: string, person_name: string, trip: array{id: string, title: string, code: string|null, departure_date: string}|null, summary: SummaryArray}
 *
 * The payment overview over many bookings: one query for the totals per booking, then the same calculation as the page
 * of one booking (PaymentSummary). Views: open (still to pay), te-laat (a deadline passed), teveel (paid too much),
 * geannuleerd (cancelled with money that still has to be paid back or settled), alles. Cancelled bookings only
 * appear in teveel, geannuleerd and alles. An anonymised one can no longer be changed, so it only stays in alles, with its
 * amounts for the books and without a name. A cancelled booking is settled when the trip price was removed and the payments equal what is left. At most MAX_ROWS bookings are read; `truncated` says
 * when there were more, so a screen or an export never shows a silently cut list as complete.
 */
final class PaymentOverview
{
    public const VIEWS = ['open' => 'Nog te betalen', 'te-laat' => 'Te laat', 'teveel' => 'Te veel betaald', 'geannuleerd' => 'Geannuleerd met betaling', 'alles' => 'Alle aanmeldingen'];

    public const MAX_ROWS = 5000;

    /** For "te-laat" the deadline is only known after the calculation: read more rows first, then filter. */
    private const LATE_PRESELECT_FACTOR = 4;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly TripDirectory $trips,
        private readonly PersonDirectory $persons,
    ) {}

    /**
     * The number of bookings in a view, for the tiles of the overview: without names or rows.
     *
     * @param  key-of<self::VIEWS>  $view
     * @return array{count: int, at_least: bool}
     */
    public function count(string $view): array
    {
        $selected = $this->select($view, null, self::MAX_ROWS);

        return ['count' => count($selected['items']), 'at_least' => $selected['truncated']];
    }

    /**
     * @return array{rows: list<OverviewRow>, truncated: bool, outstanding_cents: int}
     */
    public function load(string $view, ?string $tripId, int $maxRows = self::MAX_ROWS): array
    {
        $view = array_key_exists($view, self::VIEWS) ? $view : 'open';
        $selected = $this->select($view, $tripId, $maxRows);
        $truncated = $selected['truncated'];
        $persons = $this->persons->summariesFor(array_values(array_unique(array_map(fn (array $item): string => $item['booking']->person_id, $selected['items']))));

        $rows = [];
        foreach ($selected['items'] as ['booking' => $booking, 'trip' => $trip, 'summary' => $summary]) {
            $rows[] = [
                'id' => $booking->id,
                'reference' => $booking->reference,
                'status' => $booking->status->value,
                'status_label' => $booking->status->label(),
                'person_name' => $booking->anonymized_at !== null ? '(verwijderd)' : ($persons[$booking->person_id]['name'] ?? ''),
                'trip' => $trip === null ? null : ['id' => $trip['id'], 'title' => $trip['title'], 'code' => $trip['code'], 'departure_date' => $trip['departure_date']],
                'summary' => $summary->toArray(),
            ];
        }
        usort($rows, fn (array $left, array $right): int => self::sortKey($left) <=> self::sortKey($right));
        if ($view === 'te-laat' && count($rows) > $maxRows) {
            $rows = array_slice($rows, 0, $maxRows);
            $truncated = true;
        }
        // What a cancelled or anonymised booking still shows as a balance is not money that is to come in.
        $outstanding = 0;
        foreach ($selected['items'] as ['booking' => $booking, 'summary' => $summary]) {
            $outstanding += $booking->status === BookingStatus::Cancelled || $booking->anonymized_at !== null ? 0 : max($summary->balanceCents(), 0);
        }

        return ['rows' => $rows, 'truncated' => $truncated, 'outstanding_cents' => $outstanding];
    }

    /**
     * The bookings of a view with their trip and calculated position, in order of booking.
     *
     * @param  key-of<self::VIEWS>  $view
     * @return array{items: list<array{booking: Booking, trip: TripSummary|null, summary: PaymentSummary}>, truncated: bool}
     */
    private function select(string $view, ?string $tripId, int $maxRows): array
    {
        $closedToo = in_array($view, ['teveel', 'geannuleerd', 'alles'], true);
        $limit = $view === 'te-laat' ? $maxRows * self::LATE_PRESELECT_FACTOR : $maxRows;

        // trip_price: a line office still has to take away after a cancellation; an unknown price is added as 'overig'.
        $charges = DB::table('booking_charges')->whereNull('removed_at')->groupBy('booking_id')
            ->selectRaw("booking_id, sum(amount_cents) AS total, coalesce(sum(amount_cents) FILTER (WHERE kind IN ('boekingskosten', 'sgr')), 0) AS fees, coalesce(bool_or(kind IN ('reissom', 'overig') AND amount_cents > 0), false) AS trip_price, coalesce(bool_or(kind NOT IN ('boekingskosten', 'sgr', 'korting')), false) AS priced");
        $paid = DB::table('payments')->groupBy('booking_id')->selectRaw('booking_id, sum(amount_cents) AS paid');

        $query = Booking::query()
            ->leftJoinSub($charges, 'c', 'c.booking_id', '=', 'bookings.id')
            ->leftJoinSub($paid, 'p', 'p.booking_id', '=', 'bookings.id')
            ->select(['bookings.id', 'bookings.reference', 'bookings.trip_id', 'bookings.person_id', 'bookings.status', 'bookings.payment_choice', 'bookings.deposit_cents', 'bookings.created_at', 'bookings.anonymized_at'])
            ->selectRaw('coalesce(c.total, 0) AS total, coalesce(c.fees, 0) AS fees, coalesce(c.priced, false) AS priced, coalesce(p.paid, 0) AS paid');
        if ($tripId !== null) {
            $query->where('bookings.trip_id', $tripId);
        }
        if ($view !== 'alles') {
            $query->whereNull('bookings.anonymized_at');
        }
        if (! $closedToo) {
            $query->where('bookings.status', '!=', BookingStatus::Cancelled->value);
        }
        match ($view) {
            'teveel' => $query->whereRaw('coalesce(c.total, 0) < coalesce(p.paid, 0)'),
            'open', 'te-laat' => $query->whereRaw('coalesce(c.total, 0) > coalesce(p.paid, 0)'),
            'geannuleerd' => $query->where('bookings.status', BookingStatus::Cancelled->value)->whereRaw('coalesce(p.paid, 0) > 0')
                ->whereRaw('(coalesce(c.trip_price, false) OR coalesce(c.total, 0) <> coalesce(p.paid, 0))'),
            default => null,
        };
        $found = $query->orderBy('bookings.created_at')->orderBy('bookings.id')->limit($limit + 1)->get();
        $truncated = $found->count() > $limit;

        $trips = $this->trips->summariesFor(array_values(array_unique($found->map(fn (Booking $booking): string => $booking->trip_id)->all())));
        $terms = PaymentSettings::terms($this->settings);
        $today = PaymentLedger::today();

        $items = [];
        foreach ($found->take($limit) as $booking) {
            $trip = $trips[$booking->trip_id] ?? null;
            $summary = PaymentSummary::calculate(
                $booking->status, $booking->payment_choice, $booking->deposit_cents, $booking->created_at, $trip['departure_date'] ?? null,
                self::cents($booking->getAttribute('total')), self::cents($booking->getAttribute('fees')), (bool) $booking->getAttribute('priced'), self::cents($booking->getAttribute('paid')),
                $terms, $today,
            );
            if ($view !== 'te-laat' || $summary->overdue !== '') {
                $items[] = ['booking' => $booking, 'trip' => $trip, 'summary' => $summary];
            }
        }

        return ['items' => $items, 'truncated' => $truncated];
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
