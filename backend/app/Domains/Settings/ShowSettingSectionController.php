<?php

namespace App\Domains\Settings;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/instellingen/{group}/{section}: the fields of one section with their current values.
 */
class ShowSettingSectionController
{
    use ResolvesSection;

    public function __invoke(SettingsRegistry $registry, SectionPresenter $presenter, string $group, string $section): JsonResponse
    {
        [$settingGroup, $settingSection] = $this->resolve($registry, $group, $section);

        return response()->json($presenter->section($settingGroup, $settingSection));
    }
}
