<?php

namespace App\Domains\Guides;

use App\Domains\Audit\AuditLog;
use App\Domains\Redirects\RedirectRegistry;
use App\Support\Http\SeenVersion;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PATCH /api/reisleiders/{guide}: changes the profile, the address, online/offline or the order. Only a real change
 * is saved and audited (the names of the changed fields, never their values). A new address gets a 301 from the old.
 */
class UpdateGuideController
{
    public function __invoke(GuideRequest $request, Guide $guide, AuditLog $audit, GuidePresenter $presenter, RedirectRegistry $redirects): JsonResponse
    {
        $userId = $request->user()?->getAuthIdentifier();
        try {
            DB::transaction(function () use ($request, $guide, $audit, $userId, $redirects): void {
                $locked = Guide::query()->lockForUpdate()->findOrFail($guide->id);
                SeenVersion::check($request, $locked->updated_at, Guide::CHANGED_MEANWHILE);
                $wasVisible = $locked->isOnPublicSite();
                $locked->fill($request->values());
                if ($locked->isDirty()) {
                    $changed = implode(',', array_keys($locked->getDirty()));
                    $oldSlug = $locked->getOriginal('slug');
                    $locked->save();
                    if (is_string($oldSlug) && $oldSlug !== $locked->slug) {
                        $redirects->recordMove('/reisleider/'.$oldSlug.'/', '/reisleider/'.$locked->slug.'/', 'Reisleider kreeg een ander adres',
                            is_string($userId) ? $userId : null, $wasVisible, $locked->isOnPublicSite());
                    }
                    $audit->record('guide.updated', is_string($userId) ? $userId : null, $locked, ['fields' => $changed]);
                }
                $guide->setRawAttributes($locked->getAttributes(), true);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => 'Dit adres is al in gebruik.']);
        }

        return response()->json($presenter->detail($guide));
    }
}
