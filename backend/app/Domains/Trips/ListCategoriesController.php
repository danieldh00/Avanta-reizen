<?php

namespace App\Domains\Trips;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * GET /api/reistypes-en-landen?soort=&zoek=: all categories (about 300, so no pages), per kind on order and name,
 * with the number of photos; `soort` filters on a kind, `zoek` searches name, slug and ISO code.
 */
class ListCategoriesController
{
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'soort' => ['sometimes', 'nullable', Rule::enum(CategoryKind::class)],
            'zoek' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);
        $kind = $request->string('soort')->value();
        $search = trim($request->string('zoek')->value());

        $query = TripCategory::query()
            ->select(['id', 'slug', 'name', 'kind', 'iso_code', 'sort_order', 'show_on_home'])
            ->withCount('photos')
            ->orderBy('kind')->orderBy('sort_order')->orderBy('name')->orderBy('id');
        if ($kind !== '') {
            $query->where('kind', $kind);
        }
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($inner) => $inner->where('name', 'ilike', $pattern)
                ->orWhere('slug', 'ilike', $pattern)
                ->orWhere('iso_code', strtoupper($search)));
        }

        return response()->json(['items' => $query->get()->map(CategoryPresenter::summary(...))->all()]);
    }
}
