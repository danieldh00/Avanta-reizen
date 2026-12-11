<?php

namespace App\Domains\Settings;

/**
 * Looks up a group and section from the URL; an unknown slug answers 404.
 */
trait ResolvesSection
{
    /**
     * @return array{SettingGroup, SettingSection}
     */
    private function resolve(SettingsRegistry $registry, string $groupId, string $sectionId): array
    {
        $group = $registry->group($groupId);
        $section = $group?->section($sectionId);
        abort_if($group === null || $section === null, 404);

        return [$group, $section];
    }
}
