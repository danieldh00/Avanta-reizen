<?php

namespace App\Domains\Persons;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * POST /api/deelnemers/{person}/samenvoegen: merges this possible duplicate into the person it points to (right
 * deelnemers.wijzigen). 409 when the marking changed since the screen was opened: never merge blindly into another
 * person. The audit log records the merge and, per block the duplicate had filled, what happened to it (never values).
 */
class MergePersonsController
{
    public function __invoke(MergePersonsRequest $request, Person $person, PersonMerger $merger, AuditLog $audit): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);

        $kept = UnreadableBlock::guard($person->id, fn (): Person => DB::transaction(function () use ($request, $person, $merger, $audit, $viewer): Person {
            $pair = $merger->lockPair($person->id);
            abort_if($pair === null, 404, 'Deze deelnemer is geen mogelijk dubbel.');
            abort_if($pair['original']->id !== $request->string('with')->toString(), 409,
                'De markering is intussen gewijzigd. Controleer de keuzes en voeg opnieuw samen.');
            abort_if($pair['original']->anonymized_at !== null || $pair['duplicate']->anonymized_at !== null, 409,
                'Een gewiste deelnemer kan niet worden samengevoegd.');

            $applied = $merger->merge($pair['original'], $pair['duplicate'], $viewer, $request->fieldChoices(), $request->blockChoices());
            $blocks = array_map(fn (string $slug, string $choice): string => $slug.':'.$choice, array_keys($applied), $applied);
            $audit->record('person.merged', $viewer->id, $pair['original'], ['removed' => $person->id, 'blocks' => implode(',', $blocks)]);

            return $pair['original'];
        }));

        return response()->json(['data' => PersonPresenter::detail($kept->refresh(), $viewer)]);
    }
}
