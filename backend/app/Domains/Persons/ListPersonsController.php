<?php

namespace App\Domains\Persons;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/deelnemers?zoek=&dubbel=1&pagina=: persons by name, 50 per page. `zoek` holds up to five words that must
 * all occur in name, e-mail address or city; `dubbel=1` shows only possible duplicates. No sealed data.
 */
class ListPersonsController
{
    private const PAGE_SIZE = 50;

    private const MAX_TERMS = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $page = max(1, min(10_000, $request->integer('pagina', 1)));
        $search = $this->searched($request->string('zoek')->limit(100, '')->value());

        $paginator = (clone $search)
            ->select(['id', 'first_names', 'call_name', 'last_name', 'email', 'mobile', 'city', 'duplicate_of', 'anonymized_at', 'last_activity_at'])
            ->when($request->boolean('dubbel'), fn (Builder $query) => $query->whereNotNull('duplicate_of'))
            ->orderByRaw('lower(last_name), lower(first_names), id')
            ->paginate(self::PAGE_SIZE, page: $page);

        return response()->json([
            'items' => array_map(PersonPresenter::summary(...), $paginator->items()),
            'page' => $paginator->currentPage(),
            'pages' => $paginator->lastPage(),
            'total' => $paginator->total(),
            'duplicates' => (clone $search)->whereNotNull('duplicate_of')->count(),
        ]);
    }

    /**
     * @return Builder<Person>
     */
    private function searched(string $text): Builder
    {
        $query = Person::query();
        $terms = array_slice(preg_split('/\s+/u', mb_strtolower(trim($text)), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, self::MAX_TERMS);
        foreach ($terms as $term) {
            $query->whereRaw(
                "lower(last_name || ' ' || first_names || ' ' || call_name || ' ' || email || ' ' || city) LIKE ?",
                ['%'.addcslashes($term, '%_\\').'%'],
            );
        }

        return $query;
    }
}
