<?php

namespace App\Domains\Bookings;

use App\Domains\Identity\Permission;
use App\Domains\Identity\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Body of POST /api/aanmeldingen: a booking entered by office, with the same fields and rules as the booking form.
 * The church is only taken from a user with the right to see it (otherwise ignored). An art. 9 field needs its own
 * consent; a participant under 16 needs a parent or guardian with their consent, above 16 those fields are dropped.
 */
class StoreBookingRequest extends FormRequest
{
    /** Below this age (on the day of entering) a parent or guardian must give consent. */
    public const GUARDIAN_AGE = 16;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $text = fn (int $max, bool $required = false): array => [$required ? 'required' : 'nullable', 'string', 'max:'.$max,
            'not_regex:/[\x{0000}-\x{0008}\x{000B}-\x{001F}\x{007F}]/u'];

        return [
            'trip_id' => ['required', 'uuid'],
            'source' => ['required', Rule::in(array_map(fn (BookingSource $source): string => $source->value, BookingSource::manual()))],
            'note' => $text(BookingEvent::NOTE_MAX),
            'allow_existing' => ['sometimes', 'boolean'],
            'gender' => ['required', 'in:man,vrouw'],
            'first_names' => $text(120, true),
            'call_name' => $text(60, true),
            'last_name' => $text(120, true),
            'email' => ['required', 'string', 'email:rfc', 'max:200'],
            'mobile' => $text(30, true),
            'phone' => $text(30),
            'street' => $text(160, true),
            'postal_code' => $text(12, true),
            'city' => $text(100, true),
            'occupation' => $text(120, true),
            'birth_date' => ['required', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'nationality' => $text(60, true),
            'document_type' => ['required', 'in:paspoort,id-kaart,aanvragen'],
            'document_number' => $text(20),
            'document_valid_until' => ['nullable', 'date_format:Y-m-d'],
            'emergency_phone' => $text(30),
            'church' => $text(120),
            'consent_religion' => ['sometimes', 'boolean'],
            'particulars' => $text(2000),
            'consent_health' => ['sometimes', 'boolean'],
            'guardian_name' => $text(160),
            'guardian_relation' => ['nullable', 'in:ouder,voogd'],
            'guardian_email' => ['nullable', 'string', 'email:rfc', 'max:200'],
            'guardian_phone' => $text(30),
            'consent_guardian' => ['sometimes', 'boolean'],
            'travel_with' => $text(200),
            'earlier_trip' => ['required', 'boolean'],
            'credit_card' => ['required', 'boolean'],
            'driver_interest' => ['required', 'boolean'],
            'driver_before' => ['required', 'boolean'],
            'driver_when' => $text(200),
            'payment_choice' => ['required', 'in:aanbetaling,totaal'],
            'consent' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['consent.accepted' => 'Leg vast dat de deelnemer akkoord gaat met de voorwaarden en de privacyverklaring.'];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if ($this->mayRecordReligion() && $this->text('church') !== '' && ! $this->boolean('consent_religion')) {
                $validator->errors()->add('consent_religion', 'Zonder toestemming van de deelnemer mag het kerkgenootschap niet worden vastgelegd.');
            }
            if ($this->text('particulars') !== '' && ! $this->boolean('consent_health')) {
                $validator->errors()->add('consent_health', 'Zonder toestemming van de deelnemer mogen de bijzonderheden niet worden vastgelegd.');
            }
            if ($this->isMinor()) {
                foreach (['guardian_name' => 'de naam', 'guardian_relation' => 'ouder of voogd', 'guardian_email' => 'het e-mailadres'] as $field => $what) {
                    if ($this->text($field) === '') {
                        $validator->errors()->add($field, 'Vul '.$what.' van de ouder of voogd in (deelnemer onder 16).');
                    }
                }
                if (! $this->boolean('consent_guardian')) {
                    $validator->errors()->add('consent_guardian', 'Een deelnemer onder 16 heeft toestemming van een ouder of voogd nodig.');
                }
            }
        });
    }

    /** Whether the participant is under the guardian age today. */
    public function isMinor(): bool
    {
        $birth = CarbonImmutable::createFromFormat('Y-m-d', $this->text('birth_date'));

        return $birth !== null && $birth->age < self::GUARDIAN_AGE;
    }

    /** Whether the user may enter the church (right gegevens.religie); otherwise those fields are ignored. */
    public function mayRecordReligion(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasGlobalPermission(Permission::DataReligion);
    }

    /** One field as trimmed text ('' when missing). */
    public function text(string $field): string
    {
        $value = $this->input($field);

        return is_string($value) ? trim($value) : '';
    }
}
