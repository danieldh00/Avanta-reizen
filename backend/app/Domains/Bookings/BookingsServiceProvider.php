<?php

namespace App\Domains\Bookings;

use App\Domains\Audit\AuditLabels;
use App\Domains\Persons\InspectionSheets;
use App\Domains\Persons\OngoingBookings;
use App\Domains\Persons\Person;
use App\Domains\Persons\PersonErased;
use App\Domains\Persons\PersonsMerged;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Bookings: throttle, audit labels, the real OngoingBookings, the listeners for merging and erasing a person, and the
 * sheet "Aanmeldingen" of the inspection export, and `bookings:demo` (test data).
 */
class BookingsServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [OngoingBookings::class => BookingsUntilTripEnd::class];

    public function boot(): void
    {
        RateLimiter::for('bookings', function (Request $request): Limit {
            $id = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(120)->by(is_string($id) ? $id : (string) $request->ip());
        });
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels
            ->actions([
                'booking.created_manually' => 'Aanmelding handmatig ingevoerd',
                'booking.status_changed' => 'Status van een aanmelding gewijzigd',
                'booking.note_added' => 'Notitie bij een aanmelding toegevoegd',
            ])
            ->subject(Booking::class, 'Aanmelding'));
        $this->callAfterResolving(InspectionSheets::class, fn (InspectionSheets $sheets) => $sheets
            ->register('Aanmeldingen', fn (Person $person): array => $this->app->make(BookingInspectionSheet::class)->rows($person)));
        Event::listen(PersonsMerged::class, MoveBookingsOnMerge::class);
        Event::listen(PersonErased::class, AnonymiseBookingsOnErase::class);
        if ($this->app->runningInConsole()) {
            $this->commands([SeedDemoBookingsCommand::class]);
        }
    }
}
