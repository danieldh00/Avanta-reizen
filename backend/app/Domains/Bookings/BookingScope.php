<?php

namespace App\Domains\Bookings;

use App\Domains\Identity\Permission;
use App\Domains\Identity\User;
use App\Domains\Identity\UserDirectory;
use App\Domains\Trips\TripDirectory;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which bookings a user may see: with the right aanmeldingen for all trips everything; a trip leader (right limited to
 * their own departures) only the trips of their guide profile, and nothing without one.
 */
final class BookingScope
{
    public function __construct(private readonly TripDirectory $trips, private readonly UserDirectory $users) {}

    /**
     * @param  Builder<Booking>  $query
     * @return Builder<Booking>
     */
    public function apply(Builder $query, User $viewer): Builder
    {
        if ($viewer->hasGlobalPermission(Permission::Bookings)) {
            return $query;
        }
        $guideId = $viewer->hasPermission(Permission::Bookings) ? $this->users->guideIdOf($viewer->id) : null;
        $trips = $guideId !== null ? $this->trips->idsGuidedBy($guideId) : [];

        return $trips === [] ? $query->whereRaw('false') : $query->whereIn('trip_id', $trips);
    }
}
