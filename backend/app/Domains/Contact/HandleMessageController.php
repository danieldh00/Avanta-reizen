<?php

namespace App\Domains\Contact;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST /api/berichten/{message}/afhandelen {note}: marks a new message as handled, with who, when and an optional note.
 * 409 when someone else handled it in the meantime (two people pressing the button at once). In the audit log without
 * the content of the message or the note.
 */
class HandleMessageController
{
    public function __invoke(Request $request, ContactMessage $message, AuditLog $audit, MessagePresenter $presenter): JsonResponse
    {
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:'.ContactMessage::NOTE_MAX,
            'not_regex:/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u']]);
        $note = is_string($validated['note'] ?? null) ? trim($validated['note']) : '';
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $actor = $user->id;

        $changed = DB::transaction(function () use ($message, $note, $actor, $audit): bool {
            $updated = ContactMessage::query()->whereKey($message->id)->where('status', MessageStatus::New->value)
                ->update(['status' => MessageStatus::Handled->value, 'handled_at' => now(), 'handled_by' => $actor, 'note' => $note, 'updated_at' => now()]);
            if ($updated === 1) {
                $audit->record('contact_message.handled', $actor, $message);
            }

            return $updated === 1;
        });
        if (! $changed) {
            return response()->json(['message' => 'Dit bericht is intussen al afgehandeld.'], 409);
        }

        return response()->json(['data' => $presenter->detail($message->refresh())]);
    }
}
