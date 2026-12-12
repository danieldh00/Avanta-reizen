<?php

namespace App\Domains\Captcha;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Captcha on the public forms: the verifier for form endpoints and the throttle of the secret check in Beheer. The
 * settings are a section of Toegang en beveiliging (Identity\SecuritySettings).
 */
class CaptchaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CaptchaVerifier::class);
    }

    public function boot(): void
    {
        RateLimiter::for('captcha-check', function (Request $request): Limit {
            $id = $request->user()?->getAuthIdentifier();

            return Limit::perMinutes(10, 10)->by(is_string($id) ? $id : (string) $request->ip());
        });
    }
}
