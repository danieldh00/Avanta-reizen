<?php

namespace App\Domains\Payments;

use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingCharge;
use App\Domains\Persons\Person;
use Carbon\CarbonImmutable;

/**
 * The sheet "Betalingen" of the inspection export: every charge (also a removed one), payment and online payment of the
 * person's bookings, with the description or note.
 */
final class PaymentInspectionSheet
{
    /**
     * @return list<list<string|int|float>>
     */
    public function rows(Person $person): array
    {
        $references = Booking::query()->where('person_id', $person->id)->orderBy('created_at')->pluck('reference', 'id')->all();
        $ids = array_keys($references);
        $day = fn (\DateTimeInterface $moment): string => CarbonImmutable::instance($moment)->setTimezone('Europe/Amsterdam')->format('d-m-Y');
        $lines = [];
        foreach (BookingCharge::query()->whereIn('booking_id', $ids)->orderBy('created_at')->orderBy('id')->get() as $charge) {
            $lines[$charge->booking_id][] = [$charge->removed_at === null ? 'Bedrag' : 'Bedrag (weggehaald)', $day($charge->created_at),
                $charge->amount_cents / 100, $charge->kind->label(), $charge->description];
        }
        foreach (Payment::query()->whereIn('booking_id', $ids)->orderBy('received_on')->orderBy('id')->get() as $payment) {
            $lines[$payment->booking_id][] = ['Betaling', $payment->received_on->format('d-m-Y'), $payment->amount_cents / 100,
                $payment->method->label(), $payment->note];
        }
        foreach (OnlinePayment::query()->whereIn('booking_id', $ids)->orderBy('created_at')->orderBy('id')->get() as $online) {
            $lines[$online->booking_id][] = ['Online betaling gestart', $day($online->created_at), $online->amount_cents / 100,
                $online->status->label(), $online->provider_ref ?? ''];
        }
        $rows = [['Referentie', 'Soort', 'Datum', 'Bedrag (euro)', 'Omschrijving', 'Toelichting']];
        foreach ($references as $id => $reference) {
            foreach ($lines[$id] ?? [] as $line) {
                $rows[] = [is_string($reference) ? $reference : '', ...$line];
            }
        }

        return $rows;
    }
}
