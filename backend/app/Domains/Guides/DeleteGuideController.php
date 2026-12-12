<?php

namespace App\Domains\Guides;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * DELETE /api/reisleiders/{guide}: removes a guide and the gallery links (the photos stay in the library). Trips
 * refer to a guide from 2.A5 on and will then block this through their foreign key.
 */
class DeleteGuideController
{
    public function __invoke(Request $request, Guide $guide, AuditLog $audit): Response
    {
        $userId = $request->user()?->getAuthIdentifier();
        DB::transaction(function () use ($guide, $audit, $userId): void {
            $locked = Guide::query()->lockForUpdate()->findOrFail($guide->id);
            $audit->record('guide.deleted', is_string($userId) ? $userId : null, $locked, ['slug' => $locked->slug]);
            $locked->delete();
        });

        return response()->noContent();
    }
}
