<?php

namespace App\Domains\Guides;

use App\Domains\Audit\AuditLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PATCH /api/reisleiders/{guide}: changes the profile, the address, online/offline or the order. Only a real change
 * is saved and audited (the names of the changed fields, never their values).
 */
class UpdateGuideController
{
    public function __invoke(GuideRequest $request, Guide $guide, AuditLog $audit, GuidePresenter $presenter): JsonResponse
    {
        $userId = $request->user()?->getAuthIdentifier();
        try {
            DB::transaction(function () use ($request, $guide, $audit, $userId): void {
                $locked = Guide::query()->lockForUpdate()->findOrFail($guide->id);
                $locked->fill($request->values());
                if ($locked->isDirty()) {
                    $changed = implode(',', array_keys($locked->getDirty()));
                    $locked->save();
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
