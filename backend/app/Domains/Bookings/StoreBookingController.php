<?php

namespace App\Domains\Bookings;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\Permission;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/aanmeldingen: office enters a booking (phone, paper, mail, in person). Needs aanmeldingen for all trips
 * plus deelnemers.wijzigen, gegevens.identiteit and gegevens.gezondheid: what a user may not see, they may not enter.
 * 409 when the trip is fully booked, or when the same person already has a booking for this trip (unless
 * `allow_existing`); 422 for an unknown trip. No confirmation mail yet (comes with the mails of 2.B4).
 */
class StoreBookingController
{
    /** @var list<Permission> */
    public const RIGHTS = [Permission::Bookings, Permission::ParticipantsEdit, Permission::DataIdentity, Permission::DataHealth];

    public function __invoke(StoreBookingRequest $request, BookingWriter $writer, AuditLog $audit, BookingPresenter $presenter): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);
        foreach (self::RIGHTS as $right) {
            abort_unless($viewer->hasGlobalPermission($right), 403);
        }

        $source = BookingSource::from($request->text('source'));
        $note = $request->text('note');
        $input = $request->bookingInput();

        $result = $writer->create(
            $request->text('trip_id'), $source, $input['plain'], $input['blocks'], $input['answers'], $request->text('payment_choice'),
            $input['consents'], $input['minor'], ! $request->boolean('allow_existing'),
            function (Booking $booking) use ($source, $note, $viewer, $audit): void {
                $history = 'Handmatig ingevoerd ('.mb_strtolower($source->label()).')'.($note === '' ? '' : ': '.$note);
                $booking->events()->create(['from_status' => null, 'to_status' => BookingStatus::New, 'actor_id' => $viewer->id,
                    'note' => mb_substr($history, 0, BookingEvent::NOTE_MAX)]);
                $audit->record('booking.created_manually', $viewer->id, $booking);
            },
        );

        return match ($result['status']) {
            'unknown_trip' => response()->json(['message' => 'Deze reis bestaat niet (meer).', 'errors' => ['trip_id' => ['Deze reis bestaat niet (meer).']]], 422),
            'full' => response()->json(['message' => 'Deze reis is volgeboekt.'], 409),
            'existing' => response()->json(['message' => 'Deze deelnemer heeft al een aanmelding voor deze reis ('.$result['reference'].').', 'existing' => $result['reference']], 409),
            'created' => response()->json(['data' => $presenter->detail($result['booking'], $viewer)], 201),
        };
    }
}
