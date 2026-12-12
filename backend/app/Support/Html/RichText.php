<?php

namespace App\Support\Html;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validation of a formatted-text field (HTML from the editor): a string of at most `$maxCharacters` characters that
 * also fits the byte limit of HtmlSanitizer, so the sanitiser never cuts a text that passed the form check. Use
 * HtmlSanitizer::clean() on the value before saving; this rule does not clean.
 */
final class RichText implements ValidationRule
{
    public function __construct(private readonly int $maxCharacters) {}

    /**
     * The rules of an optional formatted-text field in a PATCH-style request.
     *
     * @return list<mixed>
     */
    public static function field(int $maxCharacters): array
    {
        return ['sometimes', 'nullable', 'string', new self($maxCharacters)];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }
        if (mb_strlen($value) > $this->maxCharacters || strlen($value) > HtmlSanitizer::MAX_INPUT) {
            $fail('De tekst is te lang.');
        }
    }
}
