<?php

namespace App\Domains\Bookings;

use App\Domains\Trips\TripDirectory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * `bookings:demo`: three made-up bookings (addresses @example.com) on the demo departures of `trips:demo`, one of
 * them confirmed, for the e2e tests and a local test environment. Goes through BookingWriter, so person, consents,
 * costs and history look like a real booking. Refuses in production; running it twice adds nothing.
 */
class SeedDemoBookingsCommand extends Command
{
    protected $signature = 'bookings:demo';

    protected $description = 'Maakt een paar verzonnen aanmeldingen aan (alleen buiten productie)';

    public function handle(BookingWriter $writer, TripDirectory $trips): int
    {
        if (app()->isProduction()) {
            $this->error('Niet in productie.');

            return self::FAILURE;
        }
        Artisan::call('trips:demo');
        $byCode = array_column($trips->upcoming(), 'id', 'code');

        $created = 0;
        foreach (self::bookings() as [$code, $person, $confirmed]) {
            $tripId = $byCode[$code] ?? null;
            if (! is_string($tripId)) {
                continue;
            }
            $result = $writer->create($tripId, BookingSource::Phone, $person, [], ['travel_with' => '', 'earlier_trip' => false,
                'credit_card' => true, 'driver_interest' => false, 'driver_before' => false, 'driver_when' => ''],
                'aanbetaling', [], false, true, function (Booking $booking) use ($confirmed): void {
                    $booking->events()->create(['from_status' => null, 'to_status' => BookingStatus::New, 'actor_id' => null, 'note' => 'Testdata']);
                    if ($confirmed) {
                        $booking->forceFill(['status' => BookingStatus::Confirmed, 'confirmed_at' => now(), 'status_changed_at' => now()])->save();
                        $booking->events()->create(['from_status' => BookingStatus::New, 'to_status' => BookingStatus::Confirmed, 'actor_id' => null, 'note' => 'Testdata']);
                    }
                });
            $created += $result['status'] === 'created' ? 1 : 0;
        }
        $this->line("Aanmeldingen aangemaakt: {$created}");

        return self::SUCCESS;
    }

    /**
     * @return list<array{0: string, 1: array<string, string>, 2: bool}>
     */
    private static function bookings(): array
    {
        $person = fn (string $gender, string $first, string $last, string $email, string $city): array => [
            'gender' => $gender, 'first_names' => $first, 'call_name' => '', 'last_name' => $last, 'email' => $email,
            'mobile' => '0612345678', 'phone' => '', 'street' => 'Teststraat 1', 'postal_code' => '1234 AB', 'city' => $city,
            'occupation' => 'Student',
        ];

        return [
            ['TEST-NO', $person('vrouw', 'Marieke', 'Testboeking', 'test-boeking-marieke@example.com', 'Kampen'), false],
            ['TEST-NO', $person('man', 'Henk', 'Testboeking', 'test-boeking-henk@example.com', 'Urk'), true],
            ['TEST-SC', $person('vrouw', 'Sanne', 'Testboeking', 'test-boeking-sanne@example.com', 'Elburg'), false],
        ];
    }
}
