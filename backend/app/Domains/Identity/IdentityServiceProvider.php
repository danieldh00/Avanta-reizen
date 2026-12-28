<?php

namespace App\Domains\Identity;

use App\Domains\Audit\AuditLabels;
use App\Domains\GoLive\GoLiveChecklist;
use App\Domains\Settings\SettingsRegistry;
use App\Support\Auth\TimingEqualiser;
use App\Support\Http\LimitKey;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Fortify;

/**
 * Logging in and out (Fortify headless), "Ingelogd blijven" per role (docs/adr/0007), the audit of auth events and
 * one Gate per right (Permission).
 */
class IdentityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Bcrypt as always, but also able to check a hash taken over from the previous CRM (docs/adr/0011).
        Hash::extend('bcrypt', fn (): LegacyScryptHasher => new LegacyScryptHasher(config()->array('hashing.bcrypt', [])));
        $this->callAfterResolving(GoLiveChecklist::class, fn (GoLiveChecklist $checks) => $checks
            ->add('Toegang en beveiliging', 20, fn (): array => $this->app->make(TwoFactorGoLiveChecks::class)()));
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels
            ->actions([
                'auth.login' => 'Ingelogd',
                'auth.logout' => 'Uitgelogd',
                'auth.failed' => 'Inloggen mislukt',
                'auth.lockout' => 'Tijdelijk geblokkeerd na te veel pogingen',
                'auth.two_factor_failed' => 'Verkeerde code bij tweestapsverificatie',
                'auth.recovery_code_used' => 'Ingelogd met een herstelcode',
                'user.two_factor_enabled' => 'Tweestapsverificatie aangezet',
                'user.two_factor_disabled' => 'Tweestapsverificatie uitgezet',
                'user.recovery_codes_viewed' => 'Herstelcodes bekeken',
                'user.recovery_codes_generated' => 'Nieuwe herstelcodes gemaakt',
                'user.admin_access' => 'Beheerderstoegang gegeven via servertaak',
            ])
            ->subject(User::class, 'Gebruiker'));
        if ($this->app->runningInConsole()) {
            $this->commands([CreateUserCommand::class, AdminAccessCommand::class]);
        }

        Fortify::authenticateUsing(fn (Request $request): ?User => $this->authenticate($request));

        Auth::guard('web')->setRememberDuration(60 * 24 * config()->integer('auth.remember_days'));

        // Five attempts per minute per e-mail address and IP, plus a wider limit per IP against spraying.
        RateLimiter::for('login', function (Request $request): array {
            $address = LimitKey::address($request);
            $email = LimitKey::email($request);
            $lockout = $this->app->make(LockoutResponse::class);

            return [
                Limit::perMinute(5)->by($email.'|'.$address)->response($lockout->forLogin($email, $address)),
                Limit::perMinute(30)->by('ip:'.$address)->response($lockout->forLogin(null, $address)),
            ];
        });
        // The 2FA code after the password, per pending login (the user's id; per IP as a fallback): five attempts per
        // minute, and at most 20 per hour and 50 per day, so someone with a leaked password cannot guess the six-digit
        // code over time. Logging in again does not reset these limits, because the key is the user, not the session.
        RateLimiter::for('two-factor', function (Request $request): array {
            $pending = $request->session()->get('login.id');
            $key = is_scalar($pending) ? 'login:'.$pending : 'ip:'.LimitKey::address($request);
            $response = $this->app->make(LockoutResponse::class)->forTwoFactor(is_string($pending) ? $pending : null, $key);

            return [
                Limit::perMinute(5)->by('minute|'.$key)->response($response),
                Limit::perHour(20)->by('hour|'.$key)->response($response),
                Limit::perDay(50)->by('day|'.$key)->response($response),
            ];
        });
        RateLimiter::for('identity', fn (Request $request): Limit => Limit::perMinute(120)->by(LimitKey::address($request)));

        Event::subscribe(AuthAuditSubscriber::class);
        $this->app->make(SettingsRegistry::class)->add(SecuritySettings::group());

        $this->defineGates();
    }

    /**
     * One Gate per right, with the right's own name (`can:reizen` on a route, Gate::allows('reizen') in code). The
     * Gate allows the right as such; for a trip-scoped role the query must still filter on the user's departures.
     */
    private function defineGates(): void
    {
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user): bool => $user->hasPermission($permission));
        }
    }

    /**
     * Checks the credentials. The remember flag is only honoured for users that may stay logged in; the request is
     * adjusted before Fortify passes the flag on to the guard.
     */
    private function authenticate(Request $request): ?User
    {
        $password = $request->string('password')->value();
        $user = User::query()->where('email', $request->string('email')->lower()->value())->first();
        if ($user === null) {
            // Same work as for a wrong password, so the response time does not reveal which addresses exist.
            TimingEqualiser::check($password);

            return null;
        }
        // A blocked user gets the same answer as a wrong password; the check comes after the hash, so the time is equal.
        if (! Hash::check($password, $user->password) || $user->isBlocked()) {
            return null;
        }

        // A hash taken over from the previous CRM was just accepted: store a bcrypt hash of the same password now.
        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $password])->save();
        }

        $request->merge(['remember' => $request->boolean('remember') && $user->mayStayLoggedIn()]);

        return $user;
    }
}
