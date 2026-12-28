<?php

namespace App\Domains\Guides;

use App\Domains\Audit\AuditLog;
use App\Domains\Redirects\RedirectRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * DELETE /api/reisleiders/{guide}: removes a guide and the gallery links (the photos stay in the library). A guide
 * with trips cannot be deleted (the foreign key of trips refuses it; the trips first get another guide). The old
 * address sends visitors to the list of guides.
 */
class DeleteGuideController
{
    public function __invoke(Request $request, Guide $guide, AuditLog $audit, RedirectRegistry $redirects): Response
    {
        $userId = $request->user()?->getAuthIdentifier();
        DB::transaction(function () use ($guide, $audit, $userId, $redirects): void {
            $locked = Guide::query()->lockForUpdate()->findOrFail($guide->id);
            if (DB::table('trips')->where('guide_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['guide' => 'Deze reisleider heeft nog reizen. Kies bij die reizen eerst een andere reisleider.']);
            }
            $audit->record('guide.deleted', is_string($userId) ? $userId : null, $locked, ['slug' => $locked->slug]);
            $locked->delete();
            $redirects->recordMove('/reisleider/'.$locked->slug.'/', '/reisleider/', 'Reisleider verwijderd', is_string($userId) ? $userId : null, $locked->isOnPublicSite());
        });

        return response()->noContent();
    }
}
