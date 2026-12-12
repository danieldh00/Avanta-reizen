<?php

namespace App\Support\PublicForms;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware for public forms: a filled-in honeypot field (`website`, hidden from people) gets the same answer
 * as a successful submission, without validating or storing anything, so a bot learns nothing.
 */
final class IgnoreHoneypot
{
    public const FIELD = 'website';

    public function handle(Request $request, Closure $next): Response
    {
        $trap = $request->input(self::FIELD);
        if ($trap !== null && $trap !== '') {
            return response()->json(self::received(), 202);
        }

        $response = $next($request);
        assert($response instanceof Response);

        return $response;
    }

    /**
     * The answer to every accepted public submission.
     *
     * @return array{message: string}
     */
    public static function received(): array
    {
        return ['message' => 'Ontvangen.'];
    }
}
