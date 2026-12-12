<?php

namespace App\Domains\Contact;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST /api/berichten/{message}/heropenen: sets a handled message back to new. Who handled it and the note stay as
 * history until it is handled again. 409 when it is already new.
 */
class ReopenMessageController
{
    public function __invoke(Request $request, ContactMessage $message, AuditLog $audit, MessagePresenter $presenter): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $actor = $user->id;
        $changed = DB::transaction(function () use ($message, $actor, $audit): bool {
            $updated = ContactMessage::query()->whereKey($message->id)->where('status', MessageStatus::Handled->value)
                ->update(['status' => MessageStatus::New->value, 'updated_at' => now()]);
            if ($updated === 1) {
                $audit->record('contact_message.reopened', $actor, $message);
            }

            return $updated === 1;
        });
        if (! $changed) {
            return response()->json(['message' => 'Dit bericht staat al op nieuw.'], 409);
        }

        return response()->json(['data' => $presenter->detail($message->refresh())]);
    }
}
