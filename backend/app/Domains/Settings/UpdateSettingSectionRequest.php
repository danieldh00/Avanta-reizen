<?php

namespace App\Domains\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input of PATCH /api/instellingen/{group}/{section}: `values` with only keys of that section, each checked against
 * its field definition. The right "systeem" is checked by the route middleware.
 */
class UpdateSettingSectionRequest extends FormRequest
{
    use ResolvesSection;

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
        $rules = ['values' => ['required', 'array:'.implode(',', $keys)]];
        foreach ($section->fields as $field) {
            $rules['values.'.$field->key] = $field->rules();
        }

        return $rules;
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
