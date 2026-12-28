<?php

namespace App\Domains\Persons;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/deelnemers/{person}/blokken/{block}/inzien: opens one sealed block. A POST (with CSRF) and not a GET,
 * because every view is a moment in the audit log; needs the right of the block.
 */
class RevealPersonBlockController
{
    public function __invoke(Request $request, Person $person, string $block, AuditLog $audit): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);
        $sealed = PersonBlock::fromSlug($block);
        abort_if($sealed === null, 404);
        abort_unless($viewer->hasGlobalPermission($sealed->permission()), 403);

        $fields = UnreadableBlock::guard($person->id, fn (): array => $person->block($sealed));
        $audit->record('person.block_viewed', $viewer->id, $person, ['block' => $sealed->slug()]);

        return response()->json(['data' => [
            'slug' => $sealed->slug(),
            'fields' => array_merge(array_fill_keys($sealed->fields(), ''), $fields),
        ]]);
    }
}
