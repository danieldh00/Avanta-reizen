<?php

namespace App\Domains\Persons;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PUT /api/deelnemers/{person}/blokken/{block}: replaces one sealed block (rights deelnemers.wijzigen and the right
 * of the block). An art. 9 block can only be filled while its consent is active; emptying is always allowed.
 */
class UpdatePersonBlockController
{
    public function __invoke(Request $request, Person $person, string $block, AuditLog $audit): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);
        $sealed = PersonBlock::fromSlug($block);
        abort_if($sealed === null, 404);
        abort_unless($viewer->hasGlobalPermission($sealed->permission()), 403);
        $rules = ['fields' => ['present', 'array:'.implode(',', $sealed->fields())]];
        foreach ($sealed->rules() as $name => $fieldRules) {
            $rules['fields.'.$name] = $fieldRules;
        }
        /** @var array{fields: array<string, string|null>} $input */
        $input = $request->validate($rules);
        $fields = $input['fields'];

        // Check the consent and write in one transaction with the person locked, the same lock the withdrawal takes:
        // a withdrawal in between can never leave a filled art. 9 block behind.
        $person = DB::transaction(function () use ($person, $sealed, $fields, $viewer, $audit): Person {
            $locked = Person::query()->whereKey($person->id)->lockForUpdate()->firstOrFail();
            // Checked on the locked row: an erasure that just finished is never undone by this write.
            abort_if($locked->anonymized_at !== null, 409, 'Deze deelnemer is gewist.');
            $filled = array_filter($fields, fn (?string $value): bool => trim((string) $value) !== '');
            $consent = $sealed->consent();
            if ($filled !== [] && $consent !== null && ! $locked->hasActiveConsent($consent)) {
                throw ValidationException::withMessages([
                    'fields' => 'Zonder toestemming van de deelnemer mag dit blok niet worden ingevuld.',
                ]);
            }

            $locked->setBlock($sealed, $fields);
            if ($locked->isDirty($sealed->value)) {
                $locked->last_activity_at = now()->toImmutable();
                $locked->save();
                $audit->record('person.block_updated', $viewer->id, $locked, ['block' => $sealed->slug()]);
            }

            return $locked;
        });

        return response()->json(['data' => PersonPresenter::detail($person, $viewer)]);
    }
}
