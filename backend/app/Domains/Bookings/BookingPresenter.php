<?php

namespace App\Domains\Bookings;

use App\Domains\Identity\Permission;
use App\Domains\Identity\User;
use App\Domains\Identity\UserDirectory;
use App\Domains\Persons\PersonDirectory;
use App\Domains\Trips\TripDirectory;
use Illuminate\Database\Eloquent\Collection;

/**
 * The JSON shape of bookings: explicitly chosen fields only, with the person and the trip from their directories (one
 * query each per page, never one per booking). Never special data.
 */
final class BookingPresenter
{
    public function __construct(
        private readonly PersonDirectory $persons,
        private readonly TripDirectory $trips,
        private readonly UserDirectory $users,
    ) {}

    /**
     * @param  list<Booking>  $bookings
     * @return list<array<string, mixed>>
     */
    public function summaries(array $bookings): array
    {
        $persons = $this->persons->summariesFor(array_map(fn (Booking $booking): string => $booking->person_id, $bookings));
        $trips = $this->trips->summariesFor(array_map(fn (Booking $booking): string => $booking->trip_id, $bookings));

        return array_map(fn (Booking $booking): array => [
            'id' => $booking->id,
            'reference' => $booking->reference,
            'status' => $booking->status->value,
            'status_label' => $booking->status->label(),
            'created_at' => $booking->created_at->toIso8601String(),
            'person' => $persons[$booking->person_id] ?? null,
            'trip' => self::trip($trips[$booking->trip_id] ?? null),
        ], $bookings);
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Booking $booking, User $viewer): array
    {
        // Office data (history with internal notes, cancel reason, payment choice and costs) only for the right on all
        // trips; a trip leader gets the booking itself, the participant and the trip.
        $internal = $viewer->hasGlobalPermission(Permission::Bookings);
        $canEdit = $internal && $booking->anonymized_at === null;
        $events = $booking->events()->when(! $internal, fn ($none) => $none->whereRaw('false'))->orderBy('created_at')->orderBy('id')->get();
        $charges = $booking->charges()->when(! $internal, fn ($none) => $none->whereRaw('false'))->orderBy('created_at')->orderBy('id')->get();
        $names = $this->users->namesFor($events->map(fn (BookingEvent $event): ?string => $event->actor_id)->all());

        return $this->summaries([$booking])[0] + [
            'source' => $booking->source->value,
            'source_label' => $booking->source->label(),
            'travel_with' => $booking->travel_with,
            'earlier_trip' => $booking->earlier_trip,
            'credit_card' => $booking->credit_card,
            'driver_interest' => $booking->driver_interest,
            'driver_before' => $booking->driver_before,
            'driver_when' => $booking->driver_when,
            'payment_choice' => $internal ? $booking->payment_choice : '',
            'price_cents' => $booking->price_cents,
            'deposit_cents' => $booking->deposit_cents,
            // What must be paid first, the same amount as on the payment page; null without a deposit term.
            'deposit_required_cents' => $internal ? self::depositRequired($booking, $charges) : null,
            'consent_at' => $booking->consent_at->toIso8601String(),
            'confirmed_at' => $booking->confirmed_at?->toIso8601String(),
            'cancelled_at' => $booking->cancelled_at?->toIso8601String(),
            'cancel_reason' => $internal ? $booking->cancel_reason : null,
            'anonymized' => $booking->anonymized_at !== null,
            'internal' => $internal,
            'can_edit' => $canEdit,
            'next_statuses' => $canEdit ? array_map(fn (BookingStatus $status): array => [
                'value' => $status->value, 'label' => $status->label(),
            ], $booking->status->next()) : [],
            'events' => $events->map(fn (BookingEvent $event): array => [
                'id' => $event->id,
                'from_status' => $event->from_status?->value,
                'to_status' => $event->to_status?->value,
                'note' => $event->note,
                'actor_name' => $event->actor_id === null ? null : ($names[$event->actor_id] ?? 'Verwijderde gebruiker'),
                'created_at' => $event->created_at->toIso8601String(),
            ])->values()->all(),
            'charges' => $charges->map(fn (BookingCharge $charge): array => [
                'id' => $charge->id,
                'kind' => $charge->kind->value,
                'label' => $charge->kind->label(),
                'description' => $charge->description,
                'amount_cents' => $charge->amount_cents,
                'removed' => $charge->removed_at !== null,
            ])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, BookingCharge>  $charges
     */
    private static function depositRequired(Booking $booking, Collection $charges): ?int
    {
        if ($booking->payment_choice === 'totaal') {
            return null;
        }
        $fees = 0;
        $total = 0;
        $priced = false;
        foreach ($charges->whereNull('removed_at') as $charge) {
            $total += $charge->amount_cents;
            $fees += $charge->kind->isFee() ? $charge->amount_cents : 0;
            $priced = $priced || $charge->kind->saysPrice();
        }
        $required = BookingCharge::depositRequired($booking->deposit_cents, $fees, $total, $priced);

        return $required === 0 ? null : $required;
    }

    /**
     * @param  array{id: string, title: string, code: string|null, departure_date: string}|null  $trip
     * @return array{id: string, title: string, code: string|null, departure_date: string}|null
     */
    private static function trip(?array $trip): ?array
    {
        return $trip === null ? null : [
            'id' => $trip['id'], 'title' => $trip['title'], 'code' => $trip['code'], 'departure_date' => $trip['departure_date'],
        ];
    }
}
