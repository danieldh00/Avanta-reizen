<?php

namespace App\Domains\Settings;

/**
 * A group in the side menu of Instellingen (Organisatie, E-mail, CRM, ...). Each domain registers its own group or
 * adds sections to a shared one through SettingsRegistry.
 */
final readonly class SettingGroup
{
    /**
     * @param  list<SettingSection>  $sections
     */
    public function __construct(
        public string $id,
        public string $title,
        public int $order,
        public array $sections,
    ) {}

    public function section(string $id): ?SettingSection
    {
        foreach ($this->sections as $section) {
            if ($section->id === $id) {
                return $section;
            }
        }

        return null;
    }
}
