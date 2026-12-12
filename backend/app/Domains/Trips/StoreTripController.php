<?php

namespace App\Domains\Trips;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\SettingsService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/reizen: creates a trip (one departure). It starts offline; without a number of places it gets the
 * default from Instellingen > Reizen.
 */
class StoreTripController
{
    public function __invoke(TripRequest $request, TripWriter $writer, AuditLog $audit, SettingsService $settings, TripPresenter $presenter): JsonResponse
    {
        $userId = $request->user()?->getAuthIdentifier();
        $values = $request->values();
        if (! array_key_exists('capacity', $values)) {
            $default = $settings->get(TripSettings::DEFAULT_CAPACITY);
            $values['capacity'] = is_int($default) ? $default : null;
        }
        try {
            $trip = DB::transaction(function () use ($request, $writer, $audit, $userId, $values): Trip {
                $trip = new Trip;
                $writer->save($trip, $values, $request->categoryIds());
                $audit->record('trip.created', is_string($userId) ? $userId : null, $trip, ['slug' => $trip->slug]);

                return $trip;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => 'Dit adres is al in gebruik.']);
        }

        return response()->json($presenter->detail($trip->refresh()), 201);
    }
}
