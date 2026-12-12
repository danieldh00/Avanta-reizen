<?php

namespace App\Domains\Settings;

use Illuminate\Validation\Rule;

/**
 * The definition of one setting: type, texts for the screen, default and limits. A domain declares its settings as
 * SettingField objects in a SettingGroup; the database only holds values that differ from the default.
 */
final readonly class SettingField
{
    /** Longest text when the field names no maximum. */
    public const DEFAULT_MAX_LENGTH = 500;

    /** Control characters never belong in a setting (line breaks only in a textarea). */
    private const CONTROL_CHARACTERS = '/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u';

    /**
     * @param  string|bool|int  $default  value when nothing is stored (a secret's default is always empty)
     * @param  array<string, string>  $choices  value => label, for SettingType::Choice
     * @param  string|null  $pattern  extra regular expression for a text value, with $patternMessage as its error
     * @param  bool  $confirmOn  turning this yes/no setting on asks for the user's password (a step with big effect)
     */
    public function __construct(
        public string $key,
        public SettingType $type,
        public string $label,
        public string|bool|int $default = '',
        public string $help = '',
        public bool $required = false,
        public ?int $min = null,
        public ?int $max = null,
        public array $choices = [],
        public ?string $pattern = null,
        public string $patternMessage = 'Deze waarde klopt niet.',
        public bool $confirmOn = false,
    ) {}

    /**
     * Laravel validation rules for an incoming value. Fields are optional in a request ("sometimes"); a sent required
     * text may not be empty. An empty secret means "keep the current one".
     *
     * @return list<mixed>
     */
    public function rules(): array
    {
        return match ($this->type) {
            SettingType::Boolean => ['sometimes', 'required', 'boolean'],
            SettingType::Integer => ['sometimes', 'required', 'integer', 'between:'.($this->min ?? 0).','.($this->max ?? PHP_INT_MAX)],
            SettingType::Choice => ['sometimes', 'required', 'string', Rule::in(array_keys($this->choices))],
            default => $this->textRules(),
        };
    }

    /**
     * @return list<mixed>
     */
    private function textRules(): array
    {
        $rules = ['sometimes', $this->required && $this->type !== SettingType::Secret ? 'required' : 'nullable', 'string'];
        $rules[] = 'max:'.($this->max ?? self::DEFAULT_MAX_LENGTH);
        $rules[] = 'not_regex:'.($this->type === SettingType::Textarea ? self::CONTROL_CHARACTERS : '/[\x{0000}-\x{001F}\x{007F}]/u');
        if ($this->type === SettingType::Secret && $this->min !== null) {
            $rules[] = 'min:'.$this->min;
        }
        if ($this->type === SettingType::Email) {
            $rules[] = 'email:rfc,strict';
        }
        if ($this->type === SettingType::Url) {
            // Only https: these addresses end up as links and in the JSON-LD of the public site.
            $rules[] = 'url:https';
        }
        if ($this->pattern !== null) {
            $rules[] = 'regex:'.$this->pattern;
        }

        return $rules;
    }

    /**
     * The validated input as it is stored: trimmed text (lower case for an e-mail address, no trailing slash for a
     * web address), a real boolean or integer.
     */
    public function normalise(mixed $input): string|bool|int
    {
        return match ($this->type) {
            SettingType::Boolean => (bool) filter_var($input, FILTER_VALIDATE_BOOL),
            SettingType::Integer => is_numeric($input) ? (int) $input : (int) $this->default,
            default => $this->normaliseText(is_scalar($input) ? (string) $input : ''),
        };
    }

    private function normaliseText(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

        return match ($this->type) {
            SettingType::Email => mb_strtolower($text),
            SettingType::Url => rtrim($text, '/'),
            default => $text,
        };
    }

    /**
     * A stored value that no longer fits the definition (changed type, removed choice) gives the default, so an old
     * row never breaks the site.
     */
    public function coerce(mixed $stored): string|bool|int
    {
        return match ($this->type) {
            SettingType::Boolean => is_bool($stored) ? $stored : $this->default,
            SettingType::Integer => is_int($stored) && $this->withinBounds($stored) ? $stored : $this->default,
            SettingType::Choice => is_string($stored) && array_key_exists($stored, $this->choices) ? $stored : $this->default,
            default => is_string($stored) ? $stored : $this->default,
        };
    }

    private function withinBounds(int $value): bool
    {
        return ($this->min === null || $value >= $this->min) && ($this->max === null || $value <= $this->max);
    }
}
