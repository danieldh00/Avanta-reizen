<?php

namespace App\Domains\Account;

use App\Domains\Audit\AuditLabels;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * The user's own account: forgotten password, changing name and password, logging out everywhere. Every change of a
 * password sends a security mail and ends the other sessions.
 */
class AccountServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels->actions([
            'account.updated' => 'Eigen account gewijzigd',
            'user.password_changed' => 'Wachtwoord gewijzigd',
            'user.logged_out_everywhere' => 'Overal uitgelogd',
            'user.password_reset_requested' => 'Wachtwoordherstel aangevraagd',
            'user.password_reset' => 'Wachtwoord hersteld',
        ]));
        // A reset mail: three per minute per address and IP, ten per IP; the answer is the same whatever happens.
        RateLimiter::for('password-forgot', fn (Request $request): array => [
            Limit::perMinute(10)->by('ip:'.$request->ip()),
            Limit::perMinute(3)->by($request->string('email')->lower()->value().'|'.$request->ip()),
        ]);
        RateLimiter::for('password-reset', fn (Request $request): array => [
            Limit::perMinute(10)->by('ip:'.$request->ip()),
            Limit::perMinute(5)->by($request->string('email')->lower()->value().'|'.$request->ip()),
        ]);
        // Changing the password checks the current one: few attempts, per user.
        RateLimiter::for('account', function (Request $request): Limit {
            $id = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(10)->by(is_string($id) ? 'user:'.$id : 'ip:'.$request->ip());
        });
    }
}
