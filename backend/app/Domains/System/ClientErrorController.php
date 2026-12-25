<?php

namespace App\Domains\System;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * POST /api/client-errors: an error in the SPA that no screen caught (Vue errorHandler, window error, unhandled
 * promise). It goes to the log as a warning with the user's id, so beheer sees errors that users only see in their
 * browser. The SPA sends the kind of error, a short message and the route name, never form data; digit runs and e-mail
 * addresses in the message are masked here again, so no personal data ends up in the log.
 */
final class ClientErrorController
{
    public function __invoke(Request $request): Response
    {
        $request->validate([
            'name' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z][A-Za-z0-9_.]*$/'],
            'message' => ['required', 'string', 'max:500'],
            'route' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9.-]*$/'],
            'source' => ['required', 'string', 'in:vue,window,promise'],
        ]);

        // Everything readable is in the message itself: the log book (Beheer > Logboek) stores no free context.
        Log::warning(sprintf(
            'Fout in het scherm van een gebruiker: %s: %s (scherm %s, %s)',
            $request->string('name')->value(),
            self::mask($request->string('message')->value()),
            $request->filled('route') ? $request->string('route')->value() : 'onbekend',
            $request->string('source')->value(),
        ), ['user_id' => $request->user()?->getAuthIdentifier()]);

        return response()->noContent();
    }

    /**
     * The message without e-mail addresses, numbers that could identify someone (four or more digits, or a phone number
     * or date written with spaces, dots, dashes or slashes) and control characters. Names cannot be recognised; the SPA
     * only sends messages of thrown errors, which the code writes itself, never form values.
     */
    public static function mask(string $message): string
    {
        $masked = preg_replace(['/[\w.+-]+@[\w-]+(\.[\w-]+)+/u', '/\+?\d[\d\s().\/-]{4,}\d|\d{4,}/', '/[\x00-\x1F\x7F]+/'], ['[e-mail]', '[getal]', ' '], $message);

        return trim($masked ?? '');
    }
}
