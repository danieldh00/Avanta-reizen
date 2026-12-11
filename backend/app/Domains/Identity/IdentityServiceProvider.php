<?php

namespace App\Domains\Identity;

use App\Domains\Audit\AuditLabels;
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
    private ?string $dummyHash = null;

    public function boot(): void
    {
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels
            ->actions([
                'auth.login' => 'Ingelogd',
                'auth.logout' => 'Uitgelogd',
                'auth.failed' => 'Inloggen mislukt',
                'auth.lockout' => 'Tijdelijk geblokkeerd na te veel pogingen',
            ])
            ->subject(User::class, 'Gebruiker'));
        if ($this->app->runningInConsole()) {
            $this->commands([CreateUserCommand::class]);
        }

        Fortify::authenticateUsing(fn (Request $request): ?User => $this->authenticate($request));

        Auth::guard('web')->setRememberDuration(60 * 24 * config()->integer('auth.remember_days'));

        // Five attempts per minute per e-mail address and IP, plus a wider limit per IP against spraying.
        RateLimiter::for('login', function (Request $request): array {
            $email = $request->string('email')->lower()->value();

            return [
                Limit::perMinute(5)->by($email.'|'.$request->ip()),
                Limit::perMinute(30)->by('ip:'.$request->ip()),
            ];
        });
        RateLimiter::for('identity', fn (Request $request): Limit => Limit::perMinute(120)->by((string) $request->ip()));

        Event::subscribe(AuthAuditSubscriber::class);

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
     * A hash with the current cost settings, made once per process, to compare against for unknown addresses.
     */
    private function dummyHash(): string
    {
        return $this->dummyHash ??= Hash::make('timing-equaliser');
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
            Hash::check($password, $this->dummyHash());

            return null;
        }
        // A blocked user gets the same answer as a wrong password; the check comes after the hash, so the time is equal.
        if (! Hash::check($password, $user->password) || $user->isBlocked()) {
            return null;
        }

        $request->merge(['remember' => $request->boolean('remember') && $user->mayStayLoggedIn()]);

        return $user;
    }
}
