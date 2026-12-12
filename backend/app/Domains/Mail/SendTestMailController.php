<?php

namespace App\Domains\Mail;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * POST /api/e-mail/testmail: sends a test mail at once with the saved mail server settings, to the given address or
 * the user's own. Answers 422 with Dutch advice when nothing is configured or the server refuses; the audit log keeps
 * whether it worked (never the address or the server's reply).
 */
class SendTestMailController
{
    public function __invoke(Request $request, SettingsTransport $transport, AuditLog $audit): JsonResponse
    {
        $input = $request->validate(['to' => ['nullable', 'string', 'max:200', 'email:rfc,strict']]);
        $user = $request->user();
        $own = $user?->getAttribute('email');
        $to = is_string($input['to'] ?? null) && $input['to'] !== '' ? mb_strtolower($input['to']) : (is_string($own) ? $own : '');
        $actorId = is_string($user?->getAuthIdentifier()) ? $user->getAuthIdentifier() : null;

        if (! $transport->server()->isConfigured()) {
            return response()->json(['message' => 'Vul eerst de mailserver en het e-mailadres van de afzender in en sla ze op.'], 422);
        }

        try {
            Notification::sendNow((new AnonymousNotifiable)->route('mail', $to), new TestMailNotification);
        } catch (TransportExceptionInterface|MailHostRejected $error) {
            $audit->record('mail.test_failed', $actorId);

            return response()->json(['message' => MailFailure::advice($error)], 422);
        }
        $audit->record('mail.test_sent', $actorId);

        return response()->json(['message' => "Testmail verstuurd naar {$to}. Kijk ook in de map met ongewenste mail."]);
    }
}
