<?php

namespace App\Domains\Media;

use App\Domains\Trips\CategoryKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Input of PATCH /api/media/{media}: the texts of a photo and the countries on it (`country_ids`, destinations
 * only; the list replaces the current one). Fields not sent stay as they are.
 */
class UpdateMediaRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $text = fn (int $max): array => ['sometimes', 'nullable', 'string', 'max:'.$max, 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u'];

        return [
            'title' => $text(200),
            'alt_text' => $text(300),
            'caption' => $text(500),
            'photographer' => $text(100),
            'country_ids' => ['sometimes', 'array', 'max:50'],
            'country_ids.*' => ['uuid', 'distinct',
                Rule::exists('trip_categories', 'id')->where('kind', CategoryKind::Destination->value)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['title' => 'titel', 'alt_text' => 'beschrijving', 'caption' => 'bijschrift', 'photographer' => 'fotograaf',
            'country_ids' => 'landen', 'country_ids.*' => 'land'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['country_ids.*.exists' => 'Kies alleen landen uit de lijst.'];
    }

    /**
     * The validated texts, trimmed; null or only spaces becomes '' (the columns are NOT NULL DEFAULT '').
     *
     * @return array<string, string>
     */
    public function texts(): array
    {
        $texts = [];
        foreach ($this->safe()->except('country_ids') as $key => $value) {
            $texts[(string) $key] = is_string($value) ? trim($value) : '';
        }

        return $texts;
    }

    /**
     * The validated country ids, or null when the field was not sent.
     *
     * @return list<string>|null
     */
    public function countryIds(): ?array
    {
        if (! $this->exists('country_ids')) {
            return null;
        }

        $ids = $this->validated('country_ids', []);

        return is_array($ids) ? array_values(array_filter($ids, is_string(...))) : [];
    }
}
