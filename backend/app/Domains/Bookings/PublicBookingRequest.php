<?php

namespace App\Domains\Bookings;

use Illuminate\Validation\Validator;

/**
 * Body of POST /api/public/aanmelden: the booking form of the public site (BookingFormRequest) plus the e-mail address
 * a second time and the captcha token. The visitor may always give the church, with its own consent.
 */
class PublicBookingRequest extends BookingFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'email_confirm' => ['required', 'string', 'max:200'],
            'captcha_token' => ['nullable', 'string', 'max:4096'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'consent.accepted' => 'Ga akkoord met de voorwaarden en de privacyverklaring.',
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);
        $validator->after(function (Validator $validator): void {
            if (! $validator->errors()->has('email') && mb_strtolower($this->text('email')) !== mb_strtolower($this->text('email_confirm'))) {
                $validator->errors()->add('email_confirm', 'De e-mailadressen zijn niet gelijk.');
            }
        });
    }

    public function mayRecordReligion(): bool
    {
        return true;
    }
}
