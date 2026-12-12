<?php

namespace App\Domains\Search;

/**
 * One hit of the search: what to show and where it opens in the SPA.
 */
final readonly class SearchHit
{
    public function __construct(
        public string $id,
        public string $label,
        public string $detail,
        public string $href,
    ) {}
}
