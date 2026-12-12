<?php

namespace Tests\Feature\Bookings;

use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingSource;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Guides\Guide;
use App\Domains\Persons\Person;
use App\Domains\Trips\Trip;
use Illuminate\Support\Str;
use Tests\Feature\Persons\PersonsTestCase;

/**
 * Shared setup for the booking tests: trips, guides, bookings and a complete body for entering a booking.
 */
abstract class BookingsTestCase extends PersonsTestCase
{
    /**
     * @param  array<string, mixed>  $values
     */
    protected function trip(string $title = 'Noorwegen', string $departure = '2027-07-01', array $values = []): Trip
    {
        $trip = new Trip(['title' => $title, 'slug' => Str::slug($title.' '.$departure), 'departure_date' => $departure] + $values);
        $trip->save();

        return $trip;
    }

    protected function guide(string $name = 'Jan'): Guide
    {
        return Guide::query()->create(['name' => $name, 'slug' => Str::slug($name.' '.Str::random(4))]);
    }

    protected function booking(Trip $trip, ?Person $person = null, BookingStatus $status = BookingStatus::New): Booking
    {
        $booking = new Booking([
            'reference' => 'AV-2026-'.strtoupper(Str::random(8)),
            'trip_id' => $trip->id,
            'person_id' => ($person ?? $this->person(['email' => Str::random(8).'@example.com']))->id,
            'status' => $status,
            'source' => BookingSource::Form,
            'payment_choice' => 'aanbetaling',
            'consent_at' => now(),
        ]);
        $booking->save();

        return $booking;
    }

    /**
     * A complete body for POST /api/aanmeldingen (adult participant, no special data).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function body(Trip $trip, array $overrides = []): array
    {
        return array_merge([
            'trip_id' => $trip->id,
            'source' => 'telefoon',
            'note' => 'Belde zelf',
            'gender' => 'vrouw',
            'first_names' => 'Johanna Maria',
            'call_name' => 'Anne',
            'last_name' => 'de Vries',
            'email' => 'anne@example.com',
            'mobile' => '0612345678',
            'street' => 'Kerkstraat 1',
            'postal_code' => '8011ab',
            'city' => 'Zwolle',
            'occupation' => 'Verpleegkundige',
            'birth_date' => '1990-02-03',
            'nationality' => 'Nederlandse',
            'document_type' => 'paspoort',
            'earlier_trip' => false,
            'credit_card' => true,
            'driver_interest' => false,
            'driver_before' => false,
            'payment_choice' => 'aanbetaling',
            'consent' => true,
        ], $overrides);
    }
}
