<?php

namespace App\Domains\Dashboard;

use App\Domains\Bookings\BookingDirectory;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Identity\Permission;
use App\Domains\Persons\PersonDirectory;
use App\Domains\Trips\TripDirectory;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Overview domain: one tile registry per request and the built-in tiles (new bookings, possible duplicate persons,
 * trips in draft). Late payments and messages register theirs in their own domain.
 */
class DashboardServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(DashboardTiles::class);
    }

    public function boot(): void
    {
        $this->callAfterResolving(DashboardTiles::class, fn (DashboardTiles $tiles) => $tiles
            ->add('new-bookings', Permission::Bookings, 'Nieuwe aanmeldingen', '/app/aanmeldingen',
                fn (): array => ['count' => app(BookingDirectory::class)->countWithStatus(BookingStatus::New)])
            ->add('duplicates', Permission::Participants, 'Mogelijk dubbele deelnemers', '/app/deelnemers',
                fn (): array => ['count' => app(PersonDirectory::class)->duplicateCount()])
            ->add('draft-trips', Permission::Trips, 'Reizen in concept', '/app/reizen',
                fn (): array => ['count' => app(TripDirectory::class)->draftCount()]));
        RateLimiter::for('overview', function (Request $request): Limit {
            $id = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(120)->by(is_string($id) ? $id : (string) $request->ip());
        });
    }
}
