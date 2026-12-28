<?php

namespace App\Domains\Bookings;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/aanmeldingen/{booking}/status: changes the status along the fixed transitions (right aanmeldingen for all
 * trips). `from` is the status the screen showed: when it changed meanwhile the answer is 409. Cancelling needs a
 * reason. The history gets a line; the audit log only the action. A booking that was already paid when it is confirmed
 * moves along to aanbetaald or betaald at once (BookingConfirmed).
 */
class ChangeBookingStatusController
{
    public function __invoke(Request $request, Booking $booking, AuditLog $audit, BookingPresenter $presenter): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);
        /** @var array{from: string, to: string, note?: string|null} $input */
        $input = $request->validate([
            'from' => ['required', Rule::enum(BookingStatus::class)],
            'to' => ['required', Rule::enum(BookingStatus::class)],
            'note' => ['nullable', 'string', 'max:'.BookingEvent::NOTE_MAX],
        ]);
        $from = BookingStatus::from($input['from']);
        $to = BookingStatus::from($input['to']);
        $note = trim((string) ($input['note'] ?? ''));

        $saved = DB::transaction(function () use ($booking, $from, $to, $note, $viewer, $audit): Booking {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->anonymized_at !== null, 409, 'Deze aanmelding is geanonimiseerd.');
            abort_if($locked->status !== $from, 409, 'De status is intussen door iemand anders gewijzigd. Bekijk de nieuwe stand en probeer het opnieuw.');
            if (! $locked->status->canBecome($to)) {
                throw ValidationException::withMessages(['to' => 'Deze statuswijziging is niet mogelijk.']);
            }
            if ($to === BookingStatus::Cancelled && $note === '') {
                throw ValidationException::withMessages(['note' => 'Vul bij annuleren een toelichting in.']);
            }

            $now = now()->toImmutable();
            $locked->status = $to;
            $locked->status_changed_at = $now;
            if ($to === BookingStatus::Confirmed && $locked->confirmed_at === null) {
                $locked->confirmed_at = $now;
            }
            if ($to === BookingStatus::Cancelled) {
                $locked->cancelled_at = $now;
                $locked->cancel_reason = $note;
            }
            $locked->save();
            $locked->events()->create(['from_status' => $from, 'to_status' => $to, 'actor_id' => $viewer->id, 'note' => $note]);
            $audit->record('booking.status_changed', $viewer->id, $locked, ['from' => $from->value, 'to' => $to->value]);
            if ($to === BookingStatus::Confirmed) {
                Event::dispatch(new BookingConfirmed($locked, $viewer->id));
            }

            return $locked;
        });

        return response()->json(['data' => $presenter->detail($saved, $viewer)]);
    }
}
