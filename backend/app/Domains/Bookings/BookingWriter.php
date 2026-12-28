<?php

namespace App\Domains\Bookings;

use App\Domains\Persons\ConsentKind;
use App\Domains\Persons\ConsentLedger;
use App\Domains\Persons\PersonDirectory;
use App\Domains\Persons\PersonRegistry;
use App\Domains\Trips\TripDirectory;
use Illuminate\Support\Facades\DB;

/**
 * Creates a booking: finds or creates the person (PersonRegistry, never overwriting), records the consents, adds the
 * initial charges and the first line of the history, all in one transaction. Bookings for one trip are serialised
 * with an advisory lock on the trip, so two bookings for the last seat never both succeed.
 */
final class BookingWriter
{
    /** Version of the consent texts of the booking form. */
    public const CONSENT_TEXT_VERSION = '2026-11-23';

    /** On a full trip the same person counts as a repeat for this long after the first booking. */
    private const REPEAT_MINUTES = 60;

    public function __construct(
        private readonly TripDirectory $trips,
        private readonly PersonDirectory $persons,
        private readonly PersonRegistry $registry,
        private readonly ConsentLedger $consents,
        private readonly BookingDirectory $bookings,
    ) {}

    /**
     * @param  array<string, string>  $plain  readable person fields
     * @param  array<string, array<string, string>>  $blocks  sealed blocks (column => fields)
     * @param  array<string, mixed>  $answers  travel_with, earlier_trip, credit_card, driver_interest, driver_before, driver_when
     * @param  list<ConsentKind>  $consents  the consents given (besides the terms)
     * @param  callable(Booking): void  $afterSave  extra steps of the caller in the same transaction (history, audit)
     * @return array{status: 'created', booking: Booking}|array{status: 'full'}|array{status: 'existing', reference: string}|array{status: 'unknown_trip'}
     */
    public function create(
        string $tripId,
        BookingSource $source,
        array $plain,
        array $blocks,
        array $answers,
        string $paymentChoice,
        array $consents,
        bool $byGuardian,
        bool $refuseExisting,
        callable $afterSave,
    ): array {
        return DB::transaction(function () use ($tripId, $source, $plain, $blocks, $answers, $paymentChoice, $consents, $byGuardian, $refuseExisting, $afterSave): array {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['booking-trip:'.$tripId]);
            $trip = $this->trips->summariesFor([$tripId])[$tripId] ?? null;
            if ($trip === null) {
                return ['status' => 'unknown_trip'];
            }
            $booked = $this->bookings->activeCounts([$tripId])[$tripId] ?? 0;
            $full = $trip['fully_booked'] || ($trip['capacity'] !== null && $booked >= $trip['capacity']);
            if ($refuseExisting) {
                // On a full trip only a booking of the last hour counts (a double click by whoever took the last seat):
                // an older one would tell a stranger who is booked, by the difference with the answer "full".
                $existing = $this->persons->whereIdentity(
                    Booking::query()->where('trip_id', $tripId)->where('status', '!=', BookingStatus::Cancelled->value)
                        ->when($full, fn ($query) => $query->where('created_at', '>', now()->subMinutes(self::REPEAT_MINUTES))),
                    'person_id', $plain['email'] ?? '', $plain['first_names'] ?? '', $plain['last_name'] ?? '',
                )->orderByDesc('created_at')->value('reference');
                if (is_string($existing)) {
                    return ['status' => 'existing', 'reference' => $existing];
                }
            }
            if ($full) {
                return ['status' => 'full'];
            }

            $person = $this->registry->register($plain, $blocks, dropGuardian: ! $byGuardian);
            $booking = new Booking([
                'reference' => $this->newReference(),
                'trip_id' => $tripId,
                'person_id' => $person->id,
                'status' => BookingStatus::New,
                'source' => $source,
                'payment_choice' => $paymentChoice,
                'price_cents' => $trip['price_cents'],
                'deposit_cents' => $trip['deposit_cents'],
                'consent_at' => now(),
            ] + $answers);
            $booking->save();
            foreach (BookingCharge::initial($trip['price_cents'], $paymentChoice) as $charge) {
                $booking->charges()->create(['kind' => $charge['kind'], 'amount_cents' => $charge['amount_cents']]);
            }
            $this->consents->record($person->id, $booking->id, [ConsentKind::Terms, ...$consents],
                $byGuardian ? 'ouder_voogd' : 'deelnemer', self::CONSENT_TEXT_VERSION);
            $afterSave($booking);

            return ['status' => 'created', 'booking' => $booking];
        });
    }

    /** A reference like AV-2026-1A2B3C4D (year in Amsterdam), unique. */
    private function newReference(): string
    {
        $year = now()->setTimezone('Europe/Amsterdam')->format('Y');
        do {
            $reference = 'AV-'.$year.'-'.strtoupper(bin2hex(random_bytes(4)));
        } while (Booking::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
