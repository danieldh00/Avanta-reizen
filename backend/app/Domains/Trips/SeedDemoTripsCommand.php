<?php

namespace App\Domains\Trips;

use Illuminate\Console\Command;

/**
 * `trips:demo`: two made-up departures (slug test-…, not published) a few months ahead, for the e2e tests of
 * bookings and a local test environment. Refuses in production; running it twice adds nothing.
 */
class SeedDemoTripsCommand extends Command
{
    protected $signature = 'trips:demo';

    protected $description = 'Maakt twee verzonnen vertrekken aan (alleen buiten productie)';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Niet in productie.');

            return self::FAILURE;
        }

        $created = 0;
        foreach (self::trips() as $values) {
            if (Trip::query()->where('slug', $values['slug'])->exists()) {
                continue;
            }
            (new Trip($values))->save();
            $created++;
        }
        $this->line("Reizen aangemaakt: {$created}");

        return self::SUCCESS;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function trips(): array
    {
        $today = now('Europe/Amsterdam')->startOfDay()->toImmutable();

        return [
            ['slug' => 'test-noorwegen', 'title' => 'Testreis Noorwegen', 'trip_code' => 'TEST-NO',
                'departure_date' => $today->addDays(90)->format('Y-m-d'), 'duration_days' => 15, 'capacity' => 15,
                'price_cents' => 129_500, 'deposit_cents' => 25_000],
            ['slug' => 'test-schotland', 'title' => 'Testreis Schotland', 'trip_code' => 'TEST-SC',
                'departure_date' => $today->addDays(150)->format('Y-m-d'), 'duration_days' => 9, 'capacity' => 2,
                'price_cents' => 89_500, 'deposit_cents' => 20_000],
        ];
    }
}
