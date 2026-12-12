<?php

namespace App\Domains\HostTasks;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PATCH /api/beheer/servertaken/{id} with `done` (true or false): tick a task off by hand or open it again, with an
 * audit entry. A task the server already did cannot be changed here (the server's word wins in the list anyway).
 * Right "systeem"; at most 60 per hour per user. Answers with the whole list; 409 when another change is still busy.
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
        try {
            $tasks->mark($id, (bool) $validated['done'], is_string($user?->getAuthIdentifier()) ? $user->getAuthIdentifier() : null);
        } catch (LockTimeoutException) {
            abort(409, 'Er wordt net een andere servertaak bijgewerkt. Probeer het opnieuw.');
        }

        return response()->json($tasks->view());
    }
}
