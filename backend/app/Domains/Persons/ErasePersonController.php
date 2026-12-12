<?php

namespace App\Domains\Persons;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/deelnemers/{person}/wissen: anonymises a person on request (rights deelnemers and avg). The user types
 * WISSEN; with a booking for a trip that has not ended the user must also confirm `ongoing`, because office can no
 * longer reach the traveller. Cannot be undone. Erasing an already erased person is a no-op (200, nothing audited).
 */
class ErasePersonController
{
    public const CONFIRMATION = 'WISSEN';

    public function __invoke(Request $request, Person $person, PersonErasure $erasure, OngoingBookings $bookings, AuditLog $audit): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);
        /** @var array{confirmation: string, ongoing?: bool} $input */
        $input = $request->validate([
            'confirmation' => ['required', 'string', 'max:20'],
            'ongoing' => ['sometimes', 'boolean'],
        ]);
        if (trim($input['confirmation']) !== self::CONFIRMATION) {
            throw ValidationException::withMessages(['confirmation' => 'Typ '.self::CONFIRMATION.' om te bevestigen.']);
        }

        DB::transaction(function () use ($person, $input, $erasure, $bookings, $audit, $viewer): void {
            $locked = Person::query()->whereKey($person->id)->lockForUpdate()->firstOrFail();
            // Erased in the meantime (by someone else or the retention run): no message as if this request did it.
            if ($locked->anonymized_at !== null) {
                return;
            }
            if (! ($input['ongoing'] ?? false) && $bookings->exist($locked->id)) {
                throw ValidationException::withMessages(['ongoing' => 'Deze persoon heeft nog een lopende of toekomstige aanmelding. Annuleer die eerst, of bevestig dat je toch wilt wissen.']);
            }
            $erasure->erase($locked);
            $audit->record('person.erased', $viewer->id, $locked);
        });

        return response()->json(['data' => PersonPresenter::detail($person->refresh(), $viewer)]);
    }
}
