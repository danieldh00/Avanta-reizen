<?php

namespace App\Domains\Guides;

use App\Domains\Audit\AuditLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/reisleiders: creates a guide from a first name (and optionally a slug). A new guide is offline and comes
 * last in the list of the site.
 */
class StoreGuideController
{
    public function __invoke(GuideRequest $request, AuditLog $audit, GuidePresenter $presenter): JsonResponse
    {
        $userId = $request->user()?->getAuthIdentifier();
        try {
            $guide = DB::transaction(function () use ($request, $audit, $userId): Guide {
                $guide = new Guide($request->values());
                $last = Guide::query()->max('sort_order');
                $guide->sort_order = (is_numeric($last) ? (int) $last : 0) + 1;
                $guide->save();
                $audit->record('guide.created', is_string($userId) ? $userId : null, $guide, ['slug' => $guide->slug]);

                return $guide;
            });
        } catch (UniqueConstraintViolationException) {
            // The slug check in GuideRequest runs before the transaction; a guide made at the same time wins.
            throw ValidationException::withMessages(['slug' => 'Dit adres is al in gebruik.']);
        }

        return response()->json($presenter->detail($guide->refresh()), 201);
    }
}
