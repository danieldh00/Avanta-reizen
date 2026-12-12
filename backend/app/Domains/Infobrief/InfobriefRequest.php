<?php

namespace App\Domains\Infobrief;

use App\Support\Html\RichText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Input of POST /api/infobrieven (with `trip_id`) and PATCH /api/infobrieven/{id}: subject, formatted text and the two
 * choices of who gets it. Every field is optional on a PATCH; the text is cleaned by the controller.
 */
class InfobriefRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'trip_id' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'uuid', Rule::exists('trips', 'id')],
            'subject' => ['sometimes', 'nullable', 'string', 'max:'.Infobrief::SUBJECT_MAX, 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u'],
            'body_html' => RichText::field(Infobrief::BODY_MAX),
            'include_new' => ['sometimes', 'boolean'],
            'include_guardians' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['trip_id' => 'reis', 'subject' => 'onderwerp', 'body_html' => 'tekst',
            'include_new' => 'nieuwe aanmeldingen', 'include_guardians' => 'ouders en voogden'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['trip_id.exists' => 'Deze reis bestaat niet (meer).', 'trip_id.prohibited' => 'De reis van een infobrief wijzigt niet.',
            'subject.not_regex' => 'Gebruik geen onzichtbare tekens.'];
    }
}
