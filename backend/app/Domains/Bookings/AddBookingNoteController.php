<?php

namespace App\Domains\Bookings;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST /api/aanmeldingen/{booking}/notities: adds a note to the history (right aanmeldingen for all trips). The note
 * gets the status of the moment, read under the lock; the audit log never holds the text.
 */
class AddBookingNoteController
{
    public function __invoke(Request $request, Booking $booking, AuditLog $audit, BookingPresenter $presenter): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);
        /** @var array{note: string} $input */
        $input = $request->validate(['note' => ['required', 'string', 'max:'.BookingEvent::NOTE_MAX]]);

        $saved = DB::transaction(function () use ($booking, $input, $viewer, $audit): Booking {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->anonymized_at !== null, 409, 'Deze aanmelding is geanonimiseerd.');
            $locked->events()->create([
                'from_status' => $locked->status, 'to_status' => $locked->status, 'actor_id' => $viewer->id, 'note' => trim($input['note']),
            ]);
            $audit->record('booking.note_added', $viewer->id, $locked);

            return $locked;
        });

        return response()->json(['data' => $presenter->detail($saved, $viewer)]);
    }
}
