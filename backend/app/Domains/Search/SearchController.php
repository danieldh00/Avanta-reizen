<?php

namespace App\Domains\Search;

use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/zoeken?q=: one search term over every source the user may search in (SearchSources), at most 5 hits per
 * source plus whether there are more. A term of fewer than 2 characters finds nothing (`too_short`). Every word must
 * occur in a hit; at most 5 words count. The user only finds what they may see on the screen of that source.
 */
class SearchController
{
    public const LIMIT = 5;

    public const MIN_LENGTH = 2;

    public function __invoke(Request $request, SearchSources $sources): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);

        $text = trim((string) preg_replace('/\s+/u', ' ', $request->string('q')->limit(100, '')->value()));
        $words = array_slice(array_values(array_filter(explode(' ', mb_strtolower($text)), fn (string $word): bool => $word !== '')), 0, 5);
        $searchable = $sources->visibleTo($viewer);
        $short = $text !== '' && mb_strlen(str_replace(' ', '', $text)) < self::MIN_LENGTH;

        $groups = [];
        if ($words !== [] && ! $short) {
            foreach ($searchable as $source) {
                $hits = ($source['find'])($words, self::LIMIT + 1);
                if ($hits === []) {
                    continue;
                }
                $groups[] = [
                    'key' => $source['key'],
                    'title' => $source['title'],
                    'more' => count($hits) > self::LIMIT,
                    'items' => array_map(fn (SearchHit $hit): array => [
                        'id' => $hit->id, 'label' => $hit->label, 'detail' => $hit->detail, 'href' => $hit->href,
                    ], array_slice($hits, 0, self::LIMIT)),
                ];
            }
        }

        return response()->json([
            'q' => $text,
            'too_short' => $short,
            'searchable' => $searchable !== [],
            'groups' => $groups,
        ]);
    }
}
