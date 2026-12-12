<?php

namespace App\Domains\Trips;

use App\Domains\Audit\AuditLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PATCH /api/reizen/{trip}: changes the fields and, when sent, the categories. Only a real change is audited (field
 * names, never values).
 */
class UpdateTripController
{
    public function __invoke(TripRequest $request, Trip $trip, TripWriter $writer, AuditLog $audit, TripPresenter $presenter): JsonResponse
    {
        $userId = $request->user()?->getAuthIdentifier();
        try {
            DB::transaction(function () use ($request, $trip, $writer, $audit, $userId): void {
                $locked = Trip::query()->lockForUpdate()->findOrFail($trip->id);
                $changed = $writer->save($locked, $request->values(), $request->categoryIds());
                if ($changed !== []) {
                    $audit->record('trip.updated', is_string($userId) ? $userId : null, $locked, ['fields' => implode(',', $changed)]);
                }
                $trip->setRawAttributes($locked->getAttributes(), true);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => 'Dit adres is al in gebruik.']);
        }

        return response()->json($presenter->detail($trip));
    }
}
