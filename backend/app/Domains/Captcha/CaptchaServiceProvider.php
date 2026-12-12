<?php

namespace App\Domains\Captcha;

use App\Domains\GoLive\GoLiveChecklist;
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
        $this->callAfterResolving(GoLiveChecklist::class, fn (GoLiveChecklist $checks) => $checks
            ->add('Toegang en beveiliging', 20, fn (): array => $this->app->make(CaptchaGoLiveChecks::class)()));
        RateLimiter::for('captcha-check', function (Request $request): Limit {
            $id = $request->user()?->getAuthIdentifier();

            return Limit::perMinutes(10, 10)->by(is_string($id) ? $id : (string) $request->ip());
        });
    }
}
