<?php

namespace App\Domains\Trips;

use App\Domains\Audit\AuditLog;
use App\Domains\Redirects\RedirectRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * DELETE /api/reistypes-en-landen/{category}: removes a category that is not in use (no photos and no trips linked).
 * A duplicate in use is merged instead. The old address sends visitors to the list of trips.
 */
class DeleteCategoryController
{
    public function __invoke(Request $request, TripCategory $category, AuditLog $audit, RedirectRegistry $redirects): Response
    {
        $userId = $request->user()?->getAuthIdentifier();
        DB::transaction(function () use ($category, $audit, $userId, $redirects): void {
            $locked = TripCategory::query()->lockForUpdate()->findOrFail($category->id);
            if ($locked->photos()->exists()) {
                throw ValidationException::withMessages(['category' => 'Er hangen foto\'s aan deze categorie. Voeg hem samen met een andere, of koppel de foto\'s eerst los.']);
            }
            if (DB::table('trip_category_links')->where('category_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['category' => 'Er hangen reizen aan deze categorie. Voeg hem samen met een andere, of haal hem eerst bij die reizen weg.']);
            }
            $audit->record('trip_category.deleted', is_string($userId) ? $userId : null, $locked, ['slug' => $locked->slug]);
            $locked->delete();
            $redirects->recordMove(TripCategory::publicPath($locked->slug), '/reis/', 'Reistype of land verwijderd', is_string($userId) ? $userId : null);
        });

        return response()->noContent();
    }
}
