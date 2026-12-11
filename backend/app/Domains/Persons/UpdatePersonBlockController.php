<?php

namespace App\Domains\Persons;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
        abort_if($person->anonymized_at !== null, 409, 'Deze deelnemer is gewist.');

        $rules = ['fields' => ['present', 'array:'.implode(',', $sealed->fields())]];
        foreach ($sealed->rules() as $name => $fieldRules) {
            $rules['fields.'.$name] = $fieldRules;
        }
        /** @var array{fields: array<string, string|null>} $input */
        $input = $request->validate($rules);
        $fields = $input['fields'];

        $filled = array_filter($fields, fn (?string $value): bool => trim((string) $value) !== '');
        $consent = $sealed->consent();
        if ($filled !== [] && $consent !== null && ! $person->hasActiveConsent($consent)) {
            throw ValidationException::withMessages([
                'fields' => 'Zonder toestemming van de deelnemer mag dit blok niet worden ingevuld.',
            ]);
        }

        $person->setBlock($sealed, $fields);
        if ($person->isDirty($sealed->value)) {
            $person->last_activity_at = now()->toImmutable();
            $person->save();
            $audit->record('person.block_updated', $viewer->id, $person, ['block' => $sealed->slug()]);
        }

        return response()->json(['data' => PersonPresenter::detail($person, $viewer)]);
    }
}
