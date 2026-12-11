<?php

namespace App\Domains\Users;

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
        // At least 12 characters and not in a known leak; the leak check fails open when the service is unreachable.
        Password::defaults(fn (): Password => Password::min(12)->max(200)->uncompromised());

        RateLimiter::for('users', fn (Request $request): Limit => Limit::perMinute(60)->by($this->userKey($request)));
        RateLimiter::for('invite-accept', fn (Request $request): array => [
            Limit::perMinute(10)->by('ip:'.$request->ip()),
            Limit::perMinute(5)->by($request->string('email')->lower()->value().'|'.$request->ip()),
        ]);
    }

    private function userKey(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? 'user:'.$id : 'ip:'.$request->ip();
    }
}
