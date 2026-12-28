<?php

namespace App\Domains\Bookings;

use App\Domains\Audit\AuditLabels;
use App\Domains\Persons\InspectionSheets;
use App\Domains\Persons\OngoingBookings;
use App\Domains\Persons\Person;
use App\Domains\Persons\PersonBookings;
use App\Domains\Persons\PersonErased;
use App\Domains\Persons\PersonsMerged;
use App\Domains\Retention\RetentionRules;
use App\Support\PublicForms\VisitorAddress;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Bookings: throttle, audit labels, OngoingBookings for the persons domain, the listeners for merging and erasing a person, and the
 * sheet "Aanmeldingen" of the inspection export, and `bookings:demo` (test data).
 */
class BookingsServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [OngoingBookings::class => BookingsUntilTripEnd::class, PersonBookings::class => BookingsOfPersons::class];

    public function boot(): void
    {
        RateLimiter::for('bookings', function (Request $request): Limit {
            $id = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(120)->by(is_string($id) ? $id : (string) $request->ip());
        });
        // Public form: as many as the old site allowed per visitor (5 per 10 minutes). The ceiling for all visitors
        // counts only valid bookings and sits in PublicBookingController, so invalid requests cannot use it up.
        RateLimiter::for('public-booking', fn (Request $request): Limit => Limit::perMinutes(10, 5)
            ->by('visitor|'.VisitorAddress::limitKey($request))->response(fn () => response()->json(
                ['message' => 'Te veel aanmeldingen in korte tijd. Probeer het over tien minuten opnieuw.'], 429)));
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels
            ->actions([
                'booking.created_manually' => 'Aanmelding handmatig ingevoerd',
                'booking.status_changed' => 'Status van een aanmelding gewijzigd',
                'booking.note_added' => 'Notitie bij een aanmelding toegevoegd',
            ])
            ->subject(Booking::class, 'Aanmelding'));
        $this->callAfterResolving(InspectionSheets::class, fn (InspectionSheets $sheets) => $sheets
            ->register('Aanmeldingen', fn (Person $person): array => $this->app->make(BookingInspectionSheet::class)->rows($person)));
        $this->callAfterResolving(RetentionRules::class, fn (RetentionRules $rules) => $rules->add($this->app->make(ExpiredBookingsRule::class)));
        Event::listen(PersonsMerged::class, MoveBookingsOnMerge::class);
        Event::listen(PersonErased::class, AnonymiseBookingsOnErase::class);
        if ($this->app->runningInConsole()) {
            $this->commands([SeedDemoBookingsCommand::class]);
        }
    }
}
