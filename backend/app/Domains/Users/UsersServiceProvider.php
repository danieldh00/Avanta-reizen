<?php

namespace App\Domains\Users;

use App\Domains\Audit\AuditLabels;
use App\Support\Http\LimitKey;
use App\Support\PublicForms\VisitorAddress;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

/**
 * User management (right `gebruikers`) and accepting an invitation. Also the password rules for every new password.
 */
class UsersServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels->actions([
            'user.invited' => 'Gebruiker uitgenodigd',
            'user.invite_resent' => 'Uitnodiging opnieuw verstuurd',
            'user.invite_accepted' => 'Uitnodiging geaccepteerd',
            'user.updated' => 'Gebruiker gewijzigd',
            'user.email_changed' => 'E-mailadres van gebruiker gewijzigd',
            'user.blocked' => 'Gebruiker geblokkeerd',
            'user.unblocked' => 'Gebruiker gedeblokkeerd',
            'user.two_factor_reset' => 'Tweestapsverificatie van gebruiker uitgezet',
        ]));
        // At least 12 characters and not in a known leak; the leak check fails open when the service is unreachable.
        Password::defaults(fn (): Password => Password::min(12)->max(200)->uncompromised());

        RateLimiter::for('users', fn (Request $request): Limit => Limit::perMinute(60)->by($this->userKey($request)));
        RateLimiter::for('active-admin', fn (Request $request): Limit => Limit::perMinute(120)->by((VisitorAddress::isSite($request) ? 'site' : 'other').'|'.LimitKey::address($request)));
        RateLimiter::for('invite-accept', fn (Request $request): array => [
            Limit::perMinute(10)->by('ip:'.LimitKey::address($request)),
            Limit::perMinute(5)->by(LimitKey::email($request).'|'.LimitKey::address($request)),
        ]);
    }

    private function userKey(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? 'user:'.$id : 'ip:'.LimitKey::address($request);
    }
}
