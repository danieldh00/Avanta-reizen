<?php

namespace App\Domains\Settings;

use LogicException;

/**
 * All setting groups of the application. A domain registers its group in its service provider
 * (`$registry->add(new SettingGroup(...))`); a key may exist only once, so one group never silently overrides
 * another's setting.
 */
final class SettingsRegistry
{
    /** @var array<string, SettingGroup> */
    private array $groups = [];

    /** @var array<string, SettingField> */
    private array $fields = [];

    /** @var array<string, true> keys of internal settings (no screen, changed only by their own domain) */
    private array $internal = [];

    public function add(SettingGroup $group): void
    {
        if (isset($this->groups[$group->id])) {
            throw new LogicException("Setting group {$group->id} is registered twice.");
        }
        foreach ($group->sections as $section) {
            foreach ($section->fields as $field) {
                if (isset($this->fields[$field->key])) {
                    throw new LogicException("Setting {$field->key} is registered twice.");
                }
                $this->fields[$field->key] = $field;
            }
        }
        $this->groups[$group->id] = $group;
    }

    /**
     * A setting without a screen: state that a domain keeps itself (e.g. which server tasks were ticked off by hand).
     * It is read with SettingsService::get and changed only with SettingsService::updateInternal; the settings API
     * never shows or changes it.
     */
    public function addInternal(SettingField $field): void
    {
        if (isset($this->fields[$field->key])) {
            throw new LogicException("Setting {$field->key} is registered twice.");
        }
        $this->fields[$field->key] = $field;
        $this->internal[$field->key] = true;
    }

    public function isInternal(string $key): bool
    {
        return isset($this->internal[$key]);
    }

    /**
     * The groups in menu order.
     *
     * @return list<SettingGroup>
     */
    public function groups(): array
    {
        $groups = array_values($this->groups);
        usort($groups, fn (SettingGroup $left, SettingGroup $right): int => [$left->order, $left->title] <=> [$right->order, $right->title]);

        return $groups;
    }

    public function group(string $id): ?SettingGroup
    {
        return $this->groups[$id] ?? null;
    }

    public function field(string $key): ?SettingField
    {
        return $this->fields[$key] ?? null;
    }
}
