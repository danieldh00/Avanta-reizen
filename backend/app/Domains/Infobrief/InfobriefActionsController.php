<?php

namespace App\Domains\Infobrief;

use App\Domains\Audit\AuditLog;
use App\Domains\Mail\MailFailure;
use App\Domains\Mail\MailHostRejected;
use App\Domains\Mail\SettingsTransport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * The actions on one infobrief: test mail to yourself, send and retry. Sending asks for `confirm=true`, so
 * a stray request cannot mail a hundred people; it works once (a second send is a 409).
 */
class InfobriefActionsController
{
    public function __construct(private readonly InfobriefSender $sender, private readonly AuditLog $audit) {}

    /**
     * POST /api/infobrieven/{infobrief}/testmail: to the address of the user only, with "[Test]" in the subject.
     */
    public function test(Request $request, string $infobrief, SettingsTransport $transport): JsonResponse
    {
        $model = Infobrief::query()->findOrFail($infobrief);
        $own = $request->user()?->getAttribute('email');
        if (! $transport->server()->isConfigured()) {
            return response()->json(['message' => InfobriefSender::NO_SERVER], 422);
        }
        try {
            $this->sender->sendTest($model, is_string($own) ? $own : '', 'Anna');
        } catch (TransportExceptionInterface|MailHostRejected $error) {
            $this->audit->record('infobrief.test_failed', InfobriefController::actor($request), $model);

            return response()->json(['message' => MailFailure::advice($error)], 422);
        }
        $this->audit->record('infobrief.test_sent', InfobriefController::actor($request), $model);

        return response()->json(['message' => 'Testmail verstuurd naar '.(is_string($own) ? $own : '').'. Kijk ook in de map met ongewenste mail.']);
    }

    /**
     * POST /api/infobrieven/{infobrief}/verzenden {confirm: true}: fixes the recipients and starts the mailing.
     */
    public function send(Request $request, string $infobrief): JsonResponse
    {
        $request->validate(['confirm' => ['required', 'accepted']], ['confirm.*' => 'Bevestig het versturen.']);
        $model = Infobrief::query()->findOrFail($infobrief);
        $actor = InfobriefController::actor($request) ?? '';
        try {
            $started = $this->sender->start($model->id, $actor);
        } catch (InfobriefNotSendable $reason) {
            return response()->json(['message' => $reason->getMessage()], 422);
        }
        abort_unless($started, 409, 'Deze infobrief is al verstuurd.');
        $this->audit->record('infobrief.sent', $actor, $model, ['trip_id' => $model->trip_id]);

        return response()->json(['message' => 'De infobrief wordt verstuurd; dat duurt even.'], 202);
    }

    /**
     * POST /api/infobrieven/{infobrief}/opnieuw: tries again for what failed or never left.
     */
    public function retry(Request $request, string $infobrief): JsonResponse
    {
        $model = Infobrief::query()->findOrFail($infobrief);
        abort_if($model->status === InfobriefStatus::Draft, 409, 'Deze infobrief is nog niet verstuurd.');
        try {
            $count = $this->sender->retry($model->id);
        } catch (InfobriefNotSendable $reason) {
            return response()->json(['message' => $reason->getMessage()], 422);
        }
        $this->audit->record('infobrief.retried', InfobriefController::actor($request), $model, ['count' => $count]);

        return response()->json(['message' => $count === 0 ? 'Er is niets om opnieuw te proberen.' : "{$count} mail(s) opnieuw in de wachtrij gezet."]);
    }
}
