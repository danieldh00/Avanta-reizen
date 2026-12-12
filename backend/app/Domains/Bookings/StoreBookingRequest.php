<?php

namespace App\Domains\Bookings;

use App\Domains\Identity\Permission;
use App\Domains\Identity\User;
use Illuminate\Validation\Rule;

/**
 * Body of POST /api/aanmeldingen: a booking entered by office, with the fields and rules of the booking form
 * (BookingFormRequest) plus how it came in and a note. The church is only taken from a user with the right to see it
 * (otherwise ignored).
 */
class StoreBookingRequest extends BookingFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'source' => ['required', Rule::in(array_map(fn (BookingSource $source): string => $source->value, BookingSource::manual()))],
            'note' => self::textRule(BookingEvent::NOTE_MAX),
            'allow_existing' => ['sometimes', 'boolean'],
        ];
    }

    /** Whether the user may enter the church (right gegevens.religie); otherwise those fields are ignored. */
    public function mayRecordReligion(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasGlobalPermission(Permission::DataReligion);
    }
}
