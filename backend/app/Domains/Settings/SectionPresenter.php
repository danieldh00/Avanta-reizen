<?php

namespace App\Domains\Settings;

/**
 * The JSON shape of settings for the screen: explicitly chosen fields only. A secret never leaves the server; the
 * screen only learns whether it is set.
 */
final class SectionPresenter
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * @return array<string, mixed>
     */
    public function section(SettingGroup $group, SettingSection $section): array
    {
        return [
            'group' => ['id' => $group->id, 'title' => $group->title],
            'section' => ['id' => $section->id, 'label' => $section->label, 'intro' => $section->intro],
            'fields' => array_map($this->field(...), $section->fields),
        ];
    }

    /**
     * @param  list<SettingGroup>  $groups
     * @return list<array<string, mixed>>
     */
    public static function groups(array $groups): array
    {
        return array_map(fn (SettingGroup $group): array => [
            'id' => $group->id,
            'title' => $group->title,
            'sections' => array_map(
                fn (SettingSection $section): array => ['id' => $section->id, 'label' => $section->label],
                $group->sections,
            ),
        ], $groups);
    }

    /**
     * @return array<string, mixed>
     */
    private function field(SettingField $field): array
    {
        $secret = $field->type === SettingType::Secret;

        return [
            'key' => $field->key,
            'type' => $field->type->value,
            'label' => $field->label,
            'help' => $field->help,
            'required' => $field->required,
            'min' => $field->min,
            'max' => $field->max ?? ($field->type->isText() ? SettingField::DEFAULT_MAX_LENGTH : null),
            'choices' => array_map(
                fn (string $value, string $label): array => ['value' => $value, 'label' => $label],
                array_keys($field->choices),
                array_values($field->choices),
            ),
            'value' => $secret ? null : $this->settings->get($field->key),
            'is_set' => $secret ? $this->settings->get($field->key) !== '' : null,
            'confirm_on' => $field->confirmOn,
        ];
    }
}
