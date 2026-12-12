<?php

namespace App\Domains\Settings;

use App\Domains\Audit\AuditLabels;
use App\Domains\GoLive\GoLiveChecklist;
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
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels
            ->actions(['settings.updated' => 'Instellingen gewijzigd']));
        $this->callAfterResolving(GoLiveChecklist::class, fn (GoLiveChecklist $checks) => $checks
            ->add('Website', 40, fn (): array => $this->app->make(OrganisationGoLiveChecks::class)()));
        RateLimiter::for('settings', fn (Request $request): Limit => Limit::perMinute(60)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
    }
}
