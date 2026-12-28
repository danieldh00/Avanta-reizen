<?php

namespace App\Domains\Traveller;

use App\Domains\Audit\AuditLabels;
use App\Domains\Persons\InspectionSheets;
use App\Domains\Persons\Person;
use App\Domains\Persons\PersonErased;
use App\Domains\Retention\RetentionRules;
use App\Support\Http\LimitKey;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Traveller account domain: the request guard `customer` (cookie `avanta_reiziger`, apart from the staff session),
 * limits per address, IP and account, audit labels and the daily purge.
 */
class TravellerServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // The cookie holds a random token that is only compared as a hash: no need to encrypt it, and Laravel's
        // cookie encryption (on for requests of the SPA) would hide it from the guard.
        EncryptCookies::except([TravellerSessions::COOKIE]);
        Auth::viaRequest('customer-cookie', fn (Request $request): ?CustomerAccount => $this->app->make(TravellerGuard::class)($request));

        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels->actions([
            'traveller.confirmed' => 'Reizigersaccount bevestigd',
            'traveller.password_reset' => 'Wachtwoord van reizigersaccount hersteld',
            'traveller.password_changed' => 'Wachtwoord van reizigersaccount gewijzigd',
            'traveller.exported' => 'Gegevens van reizigersaccount gedownload (.xlsx)',
        ]));
        $this->callAfterResolving(RetentionRules::class, fn (RetentionRules $rules) => $rules->add($this->app->make(UnusedAccountsRule::class)));
        $this->callAfterResolving(InspectionSheets::class, fn (InspectionSheets $sheets) => $sheets
            ->register('Reizigersaccount', fn (Person $person): array => $this->app->make(TravellerInspectionSheet::class)->rows($person)));
        Event::listen(PersonErased::class, DeleteAccountOnErase::class);
        if ($this->app->runningInConsole()) {
            $this->commands([PurgeTravellerCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command(PurgeTravellerCommand::class)->dailyAt('03:30'));

        RateLimiter::for('traveller-register', fn (Request $request): array => [
            Limit::perMinutes(15, 10)->by('ip:'.LimitKey::address($request)),
            Limit::perMinutes(15, 3)->by(LimitKey::email($request).'|'.LimitKey::address($request)),
        ]);
        RateLimiter::for('traveller-login', fn (Request $request): array => [
            Limit::perMinutes(15, 20)->by('ip:'.LimitKey::address($request)),
            Limit::perMinute(5)->by(LimitKey::email($request).'|'.LimitKey::address($request)),
            // No limit per account alone: that would let anyone who knows an address lock the traveller out. Guessing
            // is held back by the limits per address and IP and by the password rules (12 characters, not leaked).
        ]);
        // Confirming and resetting carry a token of 256 bits (no address in the request): a wide limit per IP is enough
        // (a group behind one address, such as a church or an office, must not lock each other out).
        RateLimiter::for('traveller-token', fn (Request $request): Limit => Limit::perMinutes(15, 60)->by('ip:'.LimitKey::address($request)));
        RateLimiter::for('traveller-link', fn (Request $request): array => [
            Limit::perMinutes(15, 10)->by('ip:'.LimitKey::address($request)),
            Limit::perMinutes(15, 5)->by(LimitKey::email($request).'|'.LimitKey::address($request)),
        ]);
        RateLimiter::for('traveller', fn (Request $request): Limit => Limit::perMinute(120)->by($this->accountKey($request)));
        RateLimiter::for('traveller-sensitive', fn (Request $request): Limit => Limit::perMinutes(15, 20)->by($this->accountKey($request)));
    }

    /**
     * Per account, or per address without a session. Laravel runs a throttle before RequireTraveller, so the session is
     * looked up here (once per request, TravellerGuard keeps it): people behind one address each have their own limit.
     */
    private function accountKey(Request $request): string
    {
        $account = $this->app->make(TravellerGuard::class)->sessionFor($request)?->account_id;

        return $account !== null ? 'traveller:'.$account : 'ip:'.LimitKey::address($request);
    }
}
