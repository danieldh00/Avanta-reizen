<?php

namespace App\Domains\Payments;

use App\Domains\Audit\AuditLabels;
use App\Support\PublicForms\VisitorAddress;
use App\Domains\Settings\SettingsRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Payments: the settings group Betalingen, the limits and the audit labels.
 */
class PaymentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->make(SettingsRegistry::class)->add(PaymentSettings::group());
        RateLimiter::for('payments', fn (Request $request): Limit => Limit::perMinute(120)->by($this->userKey($request)));
        // An export reads up to 5,000 bookings: ten per ten minutes per user.
        RateLimiter::for('payments-export', fn (Request $request): Limit => Limit::perMinutes(10, 10)->by($this->userKey($request)));
        // Public payment pages: per visitor (the real address through the site token, see VisitorAddress).
        RateLimiter::for('public-pay', fn (Request $request): Limit => Limit::perMinute(60)->by(VisitorAddress::of($request)));
        RateLimiter::for('public-pay-hook', fn (Request $request): Limit => Limit::perMinute(120)->by((string) $request->ip()));
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels->actions([
            'payment.registered' => 'Betaling geregistreerd',
            'payment.charge_added' => 'Bedrag toegevoegd bij een aanmelding',
            'payment.charge_removed' => 'Bedrag weggehaald bij een aanmelding',
            'payment.exported' => 'Betaaloverzicht geëxporteerd (.xlsx)',
        ]));
    }

    private function userKey(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : (string) $request->ip();
    }
}
