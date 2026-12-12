<?php

namespace App\Domains\Guides;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/reisleiders?zoek=: all guides in the order of the site, then by name; `zoek` searches first and last name.
 * There are a few dozen guides, so the list has no pages (at most 500 rows).
 */
class ListGuidesController
{
    public function __invoke(Request $request, GuidePresenter $presenter): JsonResponse
    {
        $search = trim($request->string('zoek')->limit(100, '')->value());
        $query = Guide::query()
            ->select(['id', 'slug', 'name', 'surname', 'published', 'sort_order', 'portrait_media_id'])
            ->orderBy('sort_order')->orderBy('name')->orderBy('surname')->orderBy('id')
            ->limit(500);
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->whereRaw("concat_ws(' ', name, surname) ilike ?", [$pattern]);
        }

        return response()->json(['items' => $presenter->summaries($query->get())]);
    }
}
