<?php

namespace App\Domains\Trips;

use App\Domains\Audit\AuditLog;
use App\Domains\Redirects\RedirectRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * DELETE /api/reizen/{trip}: removes a trip with its category links and gallery (the photos stay in the library).
 * A trip with bookings, cancelled ones included, stays: the bookings are the administration. The old address sends
 * visitors to the list of trips.
 */
class DeleteTripController
{
    public function __invoke(Request $request, Trip $trip, AuditLog $audit, RedirectRegistry $redirects): Response
    {
        $userId = $request->user()?->getAuthIdentifier();
        DB::transaction(function () use ($trip, $audit, $userId, $redirects): void {
            $locked = Trip::query()->lockForUpdate()->findOrFail($trip->id);
            if (DB::table('bookings')->where('trip_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['trip' => 'Deze reis heeft aanmeldingen en kan niet worden verwijderd. Haal de reis offline als hij niet meer op de site hoort.']);
            }
            $audit->record('trip.deleted', is_string($userId) ? $userId : null, $locked, ['slug' => $locked->slug]);
            $locked->delete();
            $redirects->recordMove($locked->ownPublicPath(), '/reis/', 'Reis verwijderd', is_string($userId) ? $userId : null, $locked->isOnPublicSite());
        });

        return response()->noContent();
    }
}
