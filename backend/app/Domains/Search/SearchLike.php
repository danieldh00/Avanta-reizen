<?php

namespace App\Domains\Search;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The shared part of the sources: every word must occur (case-insensitive) in the given expression, which is fixed SQL
 * written in the code, never input; the words go in as bound values with the wildcards escaped.
 */
final class SearchLike
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  literal-string  $expression
     * @param  list<string>  $words
     * @return Builder<TModel>
     */
    public static function everyWord(Builder $query, string $expression, array $words): Builder
    {
        foreach ($words as $word) {
            $query->whereRaw('lower('.$expression.') LIKE ?', ['%'.addcslashes($word, '%_\\').'%']);
        }

        return $query;
    }
}
