<?php

namespace App\Domains\Bookings;

use App\Domains\Identity\Permission;
use App\Domains\Identity\User;
use App\Domains\Trips\TripDirectory;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which bookings a user may see: with the right aanmeldingen for all trips everything; a trip leader (right limited to
 * their own departures) only the trips of their guide profile, and nothing without one.
 */
final class BookingScope
{
    public function __construct(private readonly TripDirectory $trips) {}

    /**
     * @param  Builder<Booking>  $query
     * @return Builder<Booking>
     */
    public function apply(Builder $query, User $viewer): Builder
    {
        if ($viewer->hasGlobalPermission(Permission::Bookings)) {
            return $query;
        }
        // Read the link fresh: the model in the session may predate it or lack the column.
        $guideId = $viewer->hasPermission(Permission::Bookings)
            ? User::query()->whereKey($viewer->getKey())->value('guide_id')
            : null;
        $trips = is_string($guideId) ? $this->trips->idsGuidedBy($guideId) : [];

        return $trips === [] ? $query->whereRaw('false') : $query->whereIn('trip_id', $trips);
    }
}
