<?php

namespace App\Providers;

use App\Support\Http\LimitKey;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Lazy loading, silently discarded attributes and missing attributes throw outside production.
        Model::shouldBeStrict(! $this->app->isProduction());

        $this->configureRateLimiting();
    }

    /**
     * Every route group has its own throttle counter (see the backend rules in CLAUDE.md).
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('system', fn (Request $request): Limit => Limit::perMinute(60)->by(LimitKey::address($request)));
        // /sanctum/csrf-cookie (the only route in the web group): every anonymous call writes a session row.
        RateLimiter::for('csrf-cookie', fn (Request $request): Limit => Limit::perMinute(30)->by(LimitKey::address($request)));
    }
}
