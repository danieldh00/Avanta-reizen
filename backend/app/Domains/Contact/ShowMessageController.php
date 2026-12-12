<?php

namespace App\Domains\Contact;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/berichten/{message}: one message with its text, the trip and who handled it.
 */
class ShowMessageController
{
    public function __invoke(ContactMessage $message, MessagePresenter $presenter): JsonResponse
    {
        return response()->json(['data' => $presenter->detail($message)]);
    }
}
