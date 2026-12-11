<?php

namespace App\Domains\Media;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/media?zoek=&pagina=: the library, newest first, 48 per page; `zoek` searches title and description.
 */
class ListMediaController
{
    private const PAGE_SIZE = 48;

    public function __invoke(Request $request): JsonResponse
    {
        $search = trim($request->string('zoek')->limit(100, '')->value());
        $page = max(1, min(10_000, $request->integer('pagina', 1)));

        $query = Media::query()
            ->select(['id', 'status', 'title', 'alt_text', 'width', 'height', 'variants', 'created_at'])
            ->where('status', '!=', MediaStatus::Failed->value)
            ->orderByDesc('created_at')->orderByDesc('id');
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($inner) => $inner->where('title', 'ilike', $pattern)->orWhere('alt_text', 'ilike', $pattern));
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
