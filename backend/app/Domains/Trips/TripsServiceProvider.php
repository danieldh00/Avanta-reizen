<?php

namespace App\Domains\Trips;

use App\Domains\Audit\AuditLabels;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Trips domain: audit labels and the throttle for the screens of travel types, countries and (later) trips and guides.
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
            ])
            ->subject(TripCategory::class, 'Reistype of land'));
        RateLimiter::for('trips', function (Request $request): Limit {
            $id = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(120)->by(is_string($id) ? $id : (string) $request->ip());
        });
    }
}
