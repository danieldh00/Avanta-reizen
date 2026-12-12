<?php

namespace App\Domains\Persons;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST /api/deelnemers/{person}/toestemmingen/{consent}/intrekken: withdraws an art. 9 consent and wipes its block
 * (right deelnemers.wijzigen). Office can process a withdrawal without the right to see the data itself. All active
 * consents of the same kind end together.
 */
class WithdrawConsentController
{
    public function __invoke(Request $request, Person $person, string $consent, AuditLog $audit): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);

        DB::transaction(function () use ($person, $consent, $viewer, $audit): void {
            // The same lock as UpdatePersonBlockController: filling and withdrawing never interleave.
            $person = Person::query()->whereKey($person->id)->lockForUpdate()->firstOrFail();
            abort_if($person->anonymized_at !== null, 409, 'Deze deelnemer is gewist.');
            $found = $person->consents()->whereKey($consent)->whereNull('withdrawn_at')->lockForUpdate()->first();
            $block = $found?->kind->block();
            abort_if($found === null || $block === null, 404);

            $person->consents()->where('kind', $found->kind->value)->whereNull('withdrawn_at')
                ->update(['withdrawn_at' => now()]);
            $person->setBlock($block, []);
            $person->last_activity_at = now()->toImmutable();
            $person->save();
            $audit->record('person.consent_withdrawn', $viewer->id, $person, ['kind' => $found->kind->value]);
        });

        return response()->json(['data' => PersonPresenter::detail($person->refresh(), $viewer)]);
    }
}
