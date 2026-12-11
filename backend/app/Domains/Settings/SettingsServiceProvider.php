<?php

namespace App\Domains\Settings;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Settings: one registry with all groups (other domains add theirs in their own provider), one service per request
 * and the throttle of the settings routes.
 */
class SettingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsRegistry::class, function (): SettingsRegistry {
            $registry = new SettingsRegistry;
            $registry->add(OrganisationSettings::group());

            return $registry;
        });
        $this->app->scoped(SettingsService::class);
    }

    public function boot(): void
    {
        RateLimiter::for('settings', fn (Request $request): Limit => Limit::perMinute(60)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
    }
}
