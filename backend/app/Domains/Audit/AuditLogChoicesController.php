<?php

namespace App\Domains\Audit;

use App\Domains\Identity\UserDirectory;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/auditlog/keuzes: the choices of the filters (users, actions, kinds of subject). Fixed lists, so the screen
 * never has to read the whole log for them.
 */
class AuditLogChoicesController
{
    public function __invoke(AuditLabels $labels, UserDirectory $users): JsonResponse
    {
        return response()->json([
            'users' => $users->all(),
            'actions' => $labels->actionChoices(),
            'subjects' => $labels->subjectChoices(),
        ]);
    }
}
