<?php

namespace App\Domains\Settings;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/instellingen: the groups and their sections for the side menu (no values).
 */
class ListSettingGroupsController
{
    public function __invoke(SettingsRegistry $registry): JsonResponse
    {
        return response()->json(['groups' => SectionPresenter::groups($registry->groups())]);
    }
}
