<?php

namespace App\Domains\Media;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/media?zoek=&land=&klaar=&pagina=: the library, newest first, 48 per page. `zoek` searches title, description
 * and the names of the countries on the photo; `land` is the id of one country. A failed upload stays in the list with
 * its reason until it is deleted; `klaar=1` (the photo picker) gives only photos that can be used.
 */
class ListMediaController
{
    private const PAGE_SIZE = 48;

    public function __invoke(Request $request): JsonResponse
    {
        $request->validate(['land' => ['sometimes', 'nullable', 'uuid']]);
        $search = trim($request->string('zoek')->limit(100, '')->value());
        $page = max(1, min(10_000, $request->integer('pagina', 1)));

        $query = Media::query()
            ->select(['id', 'status', 'title', 'alt_text', 'width', 'height', 'variants', 'failure_reason', 'created_at'])
            ->orderByDesc('created_at')->orderByDesc('id');
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($inner) => $inner->where('title', 'ilike', $pattern)->orWhere('alt_text', 'ilike', $pattern)
                ->orWhereHas('countries', fn ($country) => $country->where('name', 'ilike', $pattern)));
        }
        if ($request->filled('land')) {
            $query->whereHas('countries', fn ($country) => $country->whereKey($request->string('land')->value()));
        }
        if ($request->boolean('klaar')) {
            $query->where('status', MediaStatus::Ready->value);
        }
        $paginator = $query->paginate(self::PAGE_SIZE, page: $page);

        return response()->json([
            'items' => array_map(MediaPresenter::summary(...), $paginator->items()),
            'page' => $paginator->currentPage(),
            'pages' => $paginator->lastPage(),
            'total' => $paginator->total(),
        ]);
    }
}
