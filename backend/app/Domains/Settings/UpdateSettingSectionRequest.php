<?php

namespace App\Domains\Settings;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Input of PATCH /api/instellingen/{group}/{section}: `values` with only keys of that section, each checked against
 * its field definition, and optionally `clear` with secrets of that section to remove, and `password` (the user's own)
 * when a setting with `confirmOn` is switched on. The right "systeem" is checked by the route middleware.
 */
class UpdateSettingSectionRequest extends FormRequest
{
    use ResolvesSection;

    /** Wrong passwords per user per ten minutes before confirming is refused. */
    private const PASSWORD_ATTEMPTS = 5;

    /** @var array{SettingGroup, SettingSection}|null */
    private ?array $target = null;

    /**
     * @return array{SettingGroup, SettingSection}
     */
    public function target(): array
    {
        $group = $this->route('group');
        $section = $this->route('section');

        return $this->target ??= $this->resolve(
            app(SettingsRegistry::class),
            is_string($group) ? $group : '',
            is_string($section) ? $section : '',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        [, $section] = $this->target();
        $keys = array_map(fn (SettingField $field): string => $field->key, $section->fields);
        $secrets = array_values(array_map(
            fn (SettingField $field): string => $field->key,
            array_filter($section->fields, fn (SettingField $field): bool => $field->type === SettingType::Secret),
        ));
        $rules = [
            'values' => ['required_without:clear', 'array:'.implode(',', $keys)],
            // Secrets to remove; an empty secret in `values` keeps the current one.
            'clear' => ['sometimes', 'array', 'max:'.max(1, count($secrets))],
            'clear.*' => ['string', Rule::in($secrets)],
        ];
        foreach ($section->fields as $field) {
            $rules['values.'.$field->key] = $field->rules();
        }
        if ($this->turnsOnConfirmedField($section)) {
            // Turning on a setting with big effect (indexing by search engines) asks for the user's own password; a
            // stolen session may try it at most PASSWORD_ATTEMPTS times per ten minutes.
            if (RateLimiter::tooManyAttempts($this->passwordLimitKey(), self::PASSWORD_ATTEMPTS)) {
                throw new ThrottleRequestsException('Te vaak een verkeerd wachtwoord. Probeer het over tien minuten opnieuw.');
            }
            $rules['password'] = ['required', 'string', 'current_password:web'];
        }

        return $rules;
    }

    /**
     * A wrong password counts towards the limit; other field errors do not.
     */
    protected function failedValidation(ValidatorContract $validator): void
    {
        if ($validator->errors()->has('password') && $this->filled('password')) {
            RateLimiter::hit($this->passwordLimitKey(), 600);
        }
        parent::failedValidation($validator);
    }

    private function passwordLimitKey(): string
    {
        $id = $this->user()?->getAuthIdentifier();

        return 'settings-password:'.(is_string($id) ? $id : (string) $this->ip());
    }

    /**
     * Whether this request switches a yes/no setting with `confirmOn` from off to on.
     */
    private function turnsOnConfirmedField(SettingSection $section): bool
    {
        $values = $this->input('values');
        if (! is_array($values)) {
            return false;
        }
        $settings = app(SettingsService::class);
        foreach ($section->fields as $field) {
            if ($field->confirmOn && array_key_exists($field->key, $values)
                && filter_var($values[$field->key], FILTER_VALIDATE_BOOL) && $settings->get($field->key) !== true) {
                return true;
            }
        }

        return false;
    }

    /**
     * A secret cannot be set and cleared in one request: that input contradicts itself.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $values = $this->input('values');
            $clear = $this->input('clear');
            if (! is_array($values) || ! is_array($clear)) {
                return;
            }
            foreach ($clear as $index => $key) {
                if (is_string($key) && isset($values[$key]) && $values[$key] !== '') {
                    $validator->errors()->add('clear.'.$index, 'Vul een nieuwe waarde in of wis het geheim, niet allebei.');
                }
            }
        }];
    }

    /**
     * The validated secrets to remove.
     *
     * @return list<string>
     */
    public function secretsToClear(): array
    {
        $clear = $this->validated('clear', []);

        return is_array($clear) ? array_values(array_filter($clear, is_string(...))) : [];
    }

    /**
     * Field names in error messages: the label from the definition.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        [, $section] = $this->target();
        $names = [];
        foreach ($section->fields as $field) {
            $names['values.'.$field->key] = $field->label;
        }

        $names['clear'] = 'te wissen geheimen';
        $names['password'] = 'wachtwoord';

        return $names;
    }

    /**
     * The pattern message of a field instead of the general "format is invalid".
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        [, $section] = $this->target();
        $messages = [];
        foreach ($section->fields as $field) {
            $messages['values.'.$field->key.'.regex'] = $field->patternMessage;
            $messages['values.'.$field->key.'.not_regex'] = 'Deze tekst bevat ongeldige tekens.';
        }

        return $messages;
    }
}
