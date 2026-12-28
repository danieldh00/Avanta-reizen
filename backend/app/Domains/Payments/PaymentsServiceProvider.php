<?php

namespace App\Domains\Payments;

use App\Domains\Audit\AuditLabels;
use App\Domains\Bookings\BookingConfirmed;
use App\Domains\Dashboard\DashboardTiles;
use App\Domains\GoLive\GoLiveChecklist;
use App\Domains\Identity\Permission;
use App\Domains\Persons\InspectionSheets;
use App\Domains\Persons\Person;
use App\Domains\Persons\PersonErased;
use App\Domains\Retention\RetentionRules;
use App\Domains\Settings\SettingsRegistry;
use App\Support\Http\LimitKey;
use App\Support\PublicForms\VisitorAddress;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Payments: the settings group Betalingen, the limits, the audit labels, the tiles of the overview and the status step
 * of a booking that was paid before it was confirmed.
 */
class PaymentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->make(SettingsRegistry::class)->add(PaymentSettings::group());
        if ($this->app->runningInConsole()) {
            $this->commands([RemindPaymentsCommand::class]);
        }
        $this->callAfterResolving(RetentionRules::class, fn (RetentionRules $rules) => $rules->add($this->app->make(ExpiredBookingsRule::class)));
        $this->callAfterResolving(RetentionRules::class, fn (RetentionRules $rules) => $rules->add($this->app->make(UnpaidCancelledBookingsRule::class)));
        $this->callAfterResolving(InspectionSheets::class, fn (InspectionSheets $sheets) => $sheets
            ->register('Betalingen', fn (Person $person): array => $this->app->make(PaymentInspectionSheet::class)->rows($person)));
        Event::listen(PersonErased::class, ClearPaymentNotesOnErase::class);
        // Every morning; the command itself does nothing while Betaalherinneringen is switched off.
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule
            ->command(RemindPaymentsCommand::class)
            ->dailyAt('08:00')
            ->timezone('Europe/Amsterdam')
            ->withoutOverlapping(120));
        $this->callAfterResolving(GoLiveChecklist::class, fn (GoLiveChecklist $checks) => $checks
            ->add('Betalen', 35, fn (): array => $this->app->make(PaymentsGoLiveChecks::class)()));
        RateLimiter::for('payments', fn (Request $request): Limit => Limit::perMinute(120)->by($this->userKey($request)));
        // A reminder sends a mail: at most twenty per ten minutes per user.
        RateLimiter::for('payments-remind', fn (Request $request): Limit => Limit::perMinutes(10, 20)->by($this->userKey($request)));
        // An export reads up to 5,000 bookings: ten per ten minutes per user.
        RateLimiter::for('payments-export', fn (Request $request): Limit => Limit::perMinutes(10, 10)->by($this->userKey($request)));
        // Public payment pages: per visitor (the real address through the site token, see VisitorAddress).
        RateLimiter::for('public-pay', fn (Request $request): Limit => Limit::perMinute(60)->by(VisitorAddress::limitKey($request)));
        RateLimiter::for('public-pay-hook', fn (Request $request): Limit => Limit::perMinute(120)->by(LimitKey::address($request)));
        Event::listen(BookingConfirmed::class, AdvanceConfirmedBooking::class);
        $this->callAfterResolving(DashboardTiles::class, fn (DashboardTiles $tiles) => $tiles
            ->add('late-payments', Permission::Payments, 'Te late betalingen', '/app/betalingen?weergave=te-laat',
                fn (): array => app(PaymentOverview::class)->count('te-laat'))
            ->add('cancelled-payments', Permission::Payments, 'Geannuleerd met betaling', '/app/betalingen?weergave=geannuleerd',
                fn (): array => app(PaymentOverview::class)->count('geannuleerd')));
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels->actions([
            'payment.registered' => 'Betaling geregistreerd',
            'payment.charge_added' => 'Bedrag toegevoegd bij een aanmelding',
            'payment.charge_removed' => 'Bedrag weggehaald bij een aanmelding',
            'payment.reminder_sent' => 'Betaalherinnering gestuurd',
            'payment.exported' => 'Betaaloverzicht geëxporteerd (.xlsx)',
        ]));
    }

    private function userKey(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : (string) $request->ip();
    }
}
