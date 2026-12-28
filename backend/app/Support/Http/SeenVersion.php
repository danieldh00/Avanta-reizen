<?php

namespace App\Support\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Guards a save against overwriting someone else's work: the screen sends the `updated_at` it loaded as
 * `seen_updated_at`, and a record that changed since then answers 409. Call it on the locked row. A request without
 * the field is not checked.
 */
final class SeenVersion
{
    public static function check(Request $request, Carbon $current, string $message): void
    {
        $seen = $request->input('seen_updated_at');
        abort_if(is_string($seen) && $seen !== $current->toIso8601String(), 409, $message);
    }
}
