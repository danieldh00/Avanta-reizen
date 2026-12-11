<?php

namespace App\Domains\Settings;

use Illuminate\Http\JsonResponse;

/**
 * PATCH /api/instellingen/{group}/{section}: saves the sent values of one section (fields not sent stay as they are)
 * and answers with the section as it is now.
 */
class UpdateSettingSectionController
{
    public function __invoke(UpdateSettingSectionRequest $request, SettingsService $settings, SectionPresenter $presenter): JsonResponse
    {
        [$group, $section] = $request->target();
        /** @var array<string, mixed> $values */
        $values = $request->validated('values', []);
        $user = $request->user();
        $settings->update($group, $section, $values, is_string($user?->getAuthIdentifier()) ? $user->getAuthIdentifier() : null, $request->secretsToClear());

        return response()->json($presenter->section($group, $section));
    }
}
