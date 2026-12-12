<?php

namespace App\Domains\GoLive;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/beheer/livegang: the go-live check in groups, with the number of open lines. Right "systeem".
 */
class ShowGoLiveCheckController
{
    public function __invoke(GoLiveChecklist $checklist): JsonResponse
    {
        $open = 0;
        $groups = [];
        foreach ($checklist->run() as $group) {
            $checks = [];
            foreach ($group['checks'] as $check) {
                $open += $check->state === GoLiveState::Open ? 1 : 0;
                $checks[] = [
                    'label' => $check->label,
                    'state' => $check->state->value,
                    'state_label' => $check->state->label(),
                    'detail' => $check->detail,
                    'href' => $check->href,
                ];
            }
            $groups[] = ['title' => $group['title'], 'checks' => $checks];
        }

        return response()->json(['open' => $open, 'groups' => $groups]);
    }
}
