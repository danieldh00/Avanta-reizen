<?php

namespace App\Domains\Bookings;

use App\Domains\Persons\ConsentKind;
use App\Domains\Persons\Person;
use App\Domains\Persons\PersonBlock;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The fields and rules of the booking form, shared by office (StoreBookingRequest) and the public form
 * (PublicBookingRequest). An art. 9 field needs its own consent; a participant under 16 needs a parent or guardian
 * with their consent, above 16 those fields are dropped. `input()` turns the checked fields into what BookingWriter
 * takes.
 */
abstract class BookingFormRequest extends FormRequest
{
    /** Below this age (on the day of entering) a parent or guardian must give consent. */
    public const GUARDIAN_AGE = Person::GUARDIAN_AGE;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $text = static::textRule(...);

        return [
            'trip_id' => ['required', 'uuid'],
            'gender' => ['required', 'in:man,vrouw'],
            'first_names' => $text(120, true),
            'call_name' => $text(60, true),
            'last_name' => $text(120, true),
            'email' => ['required', 'string', 'email:rfc', 'max:200'],
            'mobile' => $text(30, true),
            'phone' => $text(30),
            'street' => $text(160, true),
            'postal_code' => [...$text(12, true), 'regex:/^[A-Za-z0-9 -]{4,10}$/'],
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
     * A rule for text without control characters (newline and tab allowed).
     *
     * @return list<string>
     */
    protected static function textRule(int $max, bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'max:'.$max, 'not_regex:/[\x{0000}-\x{0008}\x{000B}-\x{001F}\x{007F}]/u'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'consent.accepted' => 'Leg vast dat de deelnemer akkoord gaat met de voorwaarden en de privacyverklaring.',
            'postal_code.regex' => 'Vul een geldige postcode in.',
        ];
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

    /** Whether the church may be recorded from this request; otherwise those fields are ignored. */
    abstract public function mayRecordReligion(): bool;

    /**
     * The checked fields as BookingWriter takes them: readable person fields, sealed blocks (church only with
     * mayRecordReligion and filled in, parent or guardian only under 16), the answers and the consents besides the terms.
     *
     * @return array{plain: array<string, string>, blocks: array<string, array<string, string>>, answers: array<string, mixed>, consents: list<ConsentKind>, minor: bool}
     */
    public function bookingInput(): array
    {
        $minor = $this->isMinor();
        $religion = $this->mayRecordReligion() && $this->text('church') !== '';
        $health = $this->text('particulars') !== '';

        $plain = [];
        foreach (Person::PLAIN_FIELDS as $name) {
            $plain[$name] = $this->text($name);
        }
        $blocks = [];
        foreach (PersonBlock::cases() as $block) {
            $fields = [];
            foreach ($block->fields() as $name) {
                $fields[$name] = $this->text($name);
            }
            $blocks[$block->value] = $fields;
        }
        if (! $religion) {
            unset($blocks[PersonBlock::Religion->value]);
        }
        if (! $minor) {
            unset($blocks[PersonBlock::Guardian->value]);
        }

        return [
            'plain' => $plain,
            'blocks' => $blocks,
            'answers' => [
                'travel_with' => $this->text('travel_with'),
                'earlier_trip' => $this->boolean('earlier_trip'),
                'credit_card' => $this->boolean('credit_card'),
                'driver_interest' => $this->boolean('driver_interest'),
                'driver_before' => $this->boolean('driver_before'),
                'driver_when' => $this->text('driver_when'),
            ],
            'consents' => array_values(array_filter([
                $religion ? ConsentKind::Religion : null,
                $health ? ConsentKind::Health : null,
                $minor ? ConsentKind::Guardian : null,
            ])),
            'minor' => $minor,
        ];
    }

    /** One field as trimmed text ('' when missing). */
    public function text(string $field): string
    {
        $value = $this->input($field);

        return is_string($value) ? trim($value) : '';
    }
}
