<?php

namespace App\Domains\Trips;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * DELETE /api/reizen/{trip}: removes a trip with its category links and gallery (the photos stay in the library).
 * Bookings refer to a trip from 2.B3 on and will then block this through their foreign key.
 */
class DeleteTripController
{
    public function __invoke(Request $request, Trip $trip, AuditLog $audit): Response
    {
        $userId = $request->user()?->getAuthIdentifier();
        DB::transaction(function () use ($trip, $audit, $userId): void {
            $locked = Trip::query()->lockForUpdate()->findOrFail($trip->id);
            $audit->record('trip.deleted', is_string($userId) ? $userId : null, $locked, ['slug' => $locked->slug]);
            $locked->delete();
        });

        return response()->noContent();
    }
}
