<?php

namespace App\Domains\Persons;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input of PATCH /api/deelnemers/{person}: name, address and contact. Fields not sent stay as they are; the same
 * limits as the booking form.
 */
class UpdatePersonRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $text = fn (int $max, string $presence = 'sometimes'): array => [$presence, 'string', 'max:'.$max, 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u'];

        return [
            'gender' => ['sometimes', 'nullable', 'in:man,vrouw'],
            'first_names' => [...$text(120), 'filled'],
            'call_name' => ['sometimes', 'nullable', ...array_slice($text(60), 1)],
            'last_name' => [...$text(120), 'filled'],
            'email' => ['sometimes', 'filled', 'string', 'email:rfc', 'max:200'],
            'mobile' => ['sometimes', 'nullable', ...array_slice($text(30), 1)],
            'phone' => ['sometimes', 'nullable', ...array_slice($text(30), 1)],
            'street' => ['sometimes', 'nullable', ...array_slice($text(160), 1)],
            'postal_code' => ['sometimes', 'nullable', ...array_slice($text(12), 1)],
            'city' => ['sometimes', 'nullable', ...array_slice($text(100), 1)],
            'occupation' => ['sometimes', 'nullable', ...array_slice($text(120), 1)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'gender' => 'geslacht', 'first_names' => 'voornamen', 'call_name' => 'roepnaam', 'last_name' => 'achternaam',
            'email' => 'e-mailadres', 'mobile' => 'mobiel', 'phone' => 'telefoon', 'street' => 'straat en huisnummer',
            'postal_code' => 'postcode', 'city' => 'woonplaats', 'occupation' => 'beroep',
        ];
    }

    /**
     * The validated fields, trimmed; null becomes '' (the columns are NOT NULL).
     *
     * @return array<string, string>
     */
    public function fields(): array
    {
        $fields = [];
        foreach ($this->validated() as $name => $value) {
            $fields[(string) $name] = is_string($value) ? trim($value) : '';
        }

        return $fields;
    }
}
