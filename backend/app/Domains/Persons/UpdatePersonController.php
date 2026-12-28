<?php

namespace App\Domains\Persons;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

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

        // On the locked row, like the other writes: an erasure or merge that just finished is never undone.
        $person = UnreadableBlock::guard($person->id, fn (): Person => DB::transaction(function () use ($request, $person, $audit, $viewer): Person {
            $locked = Person::query()->whereKey($person->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->anonymized_at !== null, 409, 'Deze deelnemer is gewist.');
            $locked->fill($request->fields());
            $changed = array_values(array_diff(array_keys($locked->getDirty()), ['match_key']));
            if ($changed !== []) {
                $locked->last_activity_at = now()->toImmutable();
                $locked->save();
                $audit->record('person.updated', $viewer->id, $locked, ['fields' => implode(',', $changed)]);
            }

            return $locked;
        }));

        return response()->json(['data' => PersonPresenter::detail($person, $viewer)]);
    }
}
