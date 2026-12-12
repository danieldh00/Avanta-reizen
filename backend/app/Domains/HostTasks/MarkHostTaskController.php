<?php

namespace App\Domains\HostTasks;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PATCH /api/beheer/servertaken/{id} with `done` (true or false): tick a task off by hand or open it again, with an
 * audit entry. A task the server already did cannot be changed here (the server's word wins in the list anyway).
 * Right "systeem"; at most 60 per hour per user. Answers with the whole list.
 */
class MarkHostTaskController
{
    public function __invoke(Request $request, string $id, HostTaskList $tasks): JsonResponse
    {
        if (! $tasks->known($id)) {
            abort(404);
        }
        $validated = $request->validate(['done' => ['required', 'boolean']]);
        $user = $request->user();
        $tasks->mark($id, (bool) $validated['done'], is_string($user?->getAuthIdentifier()) ? $user->getAuthIdentifier() : null);

        return response()->json($tasks->view());
    }
}
