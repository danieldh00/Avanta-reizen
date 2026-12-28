<?php

namespace App\Support\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a query string with text PostgreSQL cannot store (invalid UTF-8 or a NUL character) with 422. Every search
 * and filter passes here, so no list has to check this itself and broken input never ends as a 500.
 * A route that answers such text itself leaves it out with `withoutMiddleware`.
 */
class RejectBrokenText
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $broken = false;
        $query = $request->query();
        array_walk_recursive($query, function (mixed $value, int|string $key) use (&$broken): void {
            $text = $key.(is_string($value) ? $value : '');
            $broken = $broken || str_contains($text, "\0") || ! mb_check_encoding($text, 'UTF-8');
        });
        if ($broken) {
            return response()->json(['message' => 'De zoekopdracht bevat ongeldige tekens.'], 422);
        }

        return $next($request);
    }
}
