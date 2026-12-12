<?php

namespace App\Domains\Bookings;

use App\Domains\Persons\Person;
use App\Domains\Trips\TripDirectory;
use Carbon\CarbonImmutable;

/**
 * The sheet "Aanmeldingen" of the inspection export: every booking of the person with trip, status, dates, answers,
 * payment choice and the history notes.
 */
final class BookingInspectionSheet
{
    public function __construct(private readonly TripDirectory $trips) {}

    /**
     * @return list<list<string|int|float>>
     */
    public function rows(Person $person): array
    {
        $bookings = Booking::query()->where('person_id', $person->id)->orderBy('created_at')->get();
        $trips = $this->trips->summariesFor(array_values(array_unique($bookings->map(fn (Booking $booking): string => $booking->trip_id)->all())));
        $yes = fn (bool $value): string => $value ? 'ja' : 'nee';
        $local = fn (?\DateTimeInterface $moment): string => $moment === null ? ''
            : CarbonImmutable::instance($moment)->setTimezone('Europe/Amsterdam')->format('d-m-Y H:i');

        $rows = [['Referentie', 'Reis', 'Reiscode', 'Vertrek', 'Status', 'Aangemeld', 'Bevestigd', 'Geannuleerd',
            'Reden annulering', 'Reist samen met', 'Eerder meegeweest', 'Creditcard', 'Wil chauffeur zijn', 'Eerder chauffeur',
            'Wanneer chauffeur', 'Betaalkeuze', 'Reissom (euro)', 'Historie']];
        foreach ($bookings as $booking) {
            $trip = $trips[$booking->trip_id] ?? null;
            $notes = $booking->events()->where('note', '!=', '')->orderBy('created_at')->get()->map(fn (BookingEvent $event): string => $event->note)->implode(' | ');
            $rows[] = [
                $booking->reference, $trip['title'] ?? '', $trip['code'] ?? '', $trip['departure_date'] ?? '',
                $booking->status->label(), $local($booking->created_at), $local($booking->confirmed_at),
                $local($booking->cancelled_at), $booking->cancel_reason, $booking->travel_with, $yes($booking->earlier_trip),
                $yes($booking->credit_card), $yes($booking->driver_interest), $yes($booking->driver_before),
                $booking->driver_when, $booking->payment_choice,
                $booking->price_cents === null ? '' : $booking->price_cents / 100, $notes,
            ];
        }

        return $rows;
    }
}
