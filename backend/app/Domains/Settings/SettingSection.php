<?php

namespace App\Domains\Settings;

/**
 * One section of a settings group: a heading with an introduction and the fields that are saved together.
 */
final readonly class SettingSection
{
    /**
     * @param  list<SettingField>  $fields
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $intro,
        public array $fields,
    ) {}

    public function field(string $key): ?SettingField
    {
        foreach ($this->fields as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        return null;
    }
}
