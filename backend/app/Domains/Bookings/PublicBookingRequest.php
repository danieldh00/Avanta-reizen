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
     * A web address in a name: the confirmation goes to the address in the form, so a stranger could have us mail any
     * text with a link to anybody. With a slash one letter before the dot is enough ("t.me/x");
     * a dot between initials ("J.P.", "Chr. de") is fine.
     */
    private const WEB_ADDRESS = '~://|www\.|[a-z0-9-]+\.[a-z]{2,}/|[a-z0-9-]{2,}\.(com|net|org|nl|be|eu|info|biz|io|co|nu|pro|me|app|dev|shop|store|online|site|website|xyz|top|club|link|click|live|ru|cn|uk|fr)\b~i';

    private const NAME_ONLY = 'Vul hier alleen een naam in, zonder webadres of vreemde tekens.';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        foreach (['first_names', 'call_name', 'last_name', 'guardian_name'] as $name) {
            $rules[$name] = [...(array) ($rules[$name] ?? []), 'not_regex:'.self::WEB_ADDRESS];
        }

        return $rules + [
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
            'first_names.not_regex' => self::NAME_ONLY,
            'call_name.not_regex' => self::NAME_ONLY,
            'last_name.not_regex' => self::NAME_ONLY,
            'guardian_name.not_regex' => self::NAME_ONLY,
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
