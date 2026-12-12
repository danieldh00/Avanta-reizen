<?php

namespace App\Domains\Trips;

use App\Domains\Audit\AuditLabels;
use App\Domains\Settings\SettingsRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Trips domain: audit labels, the settings group Reizen, the throttle for the screens of travel types, countries and
 * trips, and `trips:demo` (test data).
 */
class TripsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels
            ->actions([
                'trip_category.created' => 'Reistype of land aangemaakt',
                'trip_category.updated' => 'Reistype of land gewijzigd',
                'trip_category.image_set' => 'Foto van reistype of land gekozen',
                'trip_category.merged' => 'Reistypes of landen samengevoegd',
                'trip_category.deleted' => 'Reistype of land verwijderd',
                'trip.created' => 'Reis aangemaakt',
                'trip.updated' => 'Reis gewijzigd',
                'trip.photo_set' => 'Foto van reis gekozen',
                'trip.gallery_set' => 'Galerij van reis gewijzigd',
                'trip.copied' => 'Reis gekopieerd naar nieuw vertrek',
                'trip.deleted' => 'Reis verwijderd',
            ])
            ->subject(TripCategory::class, 'Reistype of land')
            ->subject(Trip::class, 'Reis'));
        $this->callAfterResolving(SettingsRegistry::class, fn (SettingsRegistry $registry) => $registry->add(TripSettings::group()));
        RateLimiter::for('trips', function (Request $request): Limit {
            $id = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(120)->by(is_string($id) ? $id : (string) $request->ip());
        });
        if ($this->app->runningInConsole()) {
            $this->commands([SeedDemoTripsCommand::class]);
        }
    }
}
