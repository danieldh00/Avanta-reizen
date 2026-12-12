<?php

namespace App\Domains\Contact;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Body of POST /api/public/contact: the fields of the contact form of the current site (name, phone, e-mail address,
 * subject, message, consent with the privacy statement), the trip the visitor came from and the captcha token.
 */
class PublicContactRequest extends FormRequest
{
    private const LINE = 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u';

    private const TEXT = 'not_regex:/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', self::LINE],
            'phone' => ['nullable', 'string', 'max:30', self::LINE],
            'email' => ['required', 'string', 'email:rfc', 'max:200'],
            'subject' => ['nullable', 'string', 'max:150', self::LINE],
            'message' => ['required', 'string', 'max:5000', self::TEXT],
            'consent' => ['accepted'],
            'trip_id' => ['nullable', 'uuid'],
            'captcha_token' => ['nullable', 'string', 'max:4096'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['consent.accepted' => 'Ga akkoord met de privacyverklaring om je bericht te versturen.'];
    }

    /** One field as trimmed text ('' when missing). */
    public function text(string $field): string
    {
        $value = $this->input($field);

        return is_string($value) ? trim($value) : '';
    }
}
