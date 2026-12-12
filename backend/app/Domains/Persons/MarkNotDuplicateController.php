<?php

namespace App\Domains\Persons;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST /api/deelnemers/{person}/niet-dubbel: removes the marking "possible duplicate" (right deelnemers.wijzigen).
 * 404 when the person was not (or no longer) marked.
 */
class MarkNotDuplicateController
{
    public function __invoke(Request $request, Person $person, AuditLog $audit): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);

        DB::transaction(function () use ($person, $viewer, $audit): void {
            $updated = Person::query()->whereKey($person->id)->whereNotNull('duplicate_of')
                ->update(['duplicate_of' => null, 'updated_at' => now()]);
            abort_if($updated === 0, 404, 'Deze deelnemer is geen mogelijk dubbel.');
            $audit->record('person.not_duplicate', $viewer->id, $person);
        });

        return response()->json(['data' => PersonPresenter::detail($person->refresh(), $viewer)]);
    }
}
