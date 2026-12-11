<?php

namespace App\Domains\Persons;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;

/**
 * PATCH /api/deelnemers/{person}: changes name, address and contact (right deelnemers.wijzigen). The audit log names
 * the changed fields, never their values.
 */
class UpdatePersonController
{
    public function __invoke(UpdatePersonRequest $request, Person $person, AuditLog $audit): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);
        abort_if($person->anonymized_at !== null, 409, 'Deze deelnemer is gewist.');

        $person->fill($request->fields());
        $changed = array_values(array_diff(array_keys($person->getDirty()), ['match_key']));
        if ($changed !== []) {
            $person->last_activity_at = now()->toImmutable();
            $person->save();
            $audit->record('person.updated', $viewer->id, $person, ['fields' => implode(',', $changed)]);
        }

        return response()->json(['data' => PersonPresenter::detail($person, $viewer)]);
    }
}
