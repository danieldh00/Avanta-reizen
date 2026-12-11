<?php

namespace App\Domains\Media;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input of PATCH /api/media/{media}: the texts of a photo. Fields not sent stay as they are.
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
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['title' => 'titel', 'alt_text' => 'beschrijving', 'caption' => 'bijschrift', 'photographer' => 'fotograaf'];
    }

    /**
     * The validated texts, trimmed; null or only spaces becomes '' (the columns are NOT NULL DEFAULT '').
     *
     * @return array<string, string>
     */
    public function texts(): array
    {
        $texts = [];
        foreach ($this->validated() as $key => $value) {
            $texts[(string) $key] = is_string($value) ? trim($value) : '';
        }

        return $texts;
    }
}
