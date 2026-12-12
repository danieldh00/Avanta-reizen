<?php

namespace App\Domains\Contact;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * DELETE /api/berichten/{message}: removes a message for good (for instance spam). In the audit log with only the id.
 */
class DeleteMessageController
{
    public function __invoke(Request $request, ContactMessage $message, AuditLog $audit): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $actor = $user->id;
        DB::transaction(function () use ($message, $actor, $audit): void {
            $audit->record('contact_message.deleted', $actor, $message);
            $message->delete();
        });

        return response()->noContent();
    }
}
