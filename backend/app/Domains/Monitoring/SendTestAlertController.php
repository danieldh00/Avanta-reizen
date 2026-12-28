<?php

namespace App\Domains\Monitoring;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/systeem/testmelding (right "systeem"): sends a test alert through every channel that is set and calls the
 * heartbeat, with the saved settings. The answer says per channel whether it worked, never an address or a reply.
 */
class SendTestAlertController
{
    private const LABELS = ['mail' => 'mail', 'webhook' => 'webhook', 'heartbeat' => 'heartbeat'];

    public function __invoke(Request $request, MonitorRunner $runner, AuditLog $audit): JsonResponse
    {
        $outcome = $runner->test();
        $id = $request->user()?->getAuthIdentifier();
        $audit->record('monitor.test_alert', is_string($id) ? $id : null);

        if (array_filter($outcome, fn (?bool $worked): bool => $worked !== null) === []) {
            return response()->json(['message' => 'Er is nog geen kanaal ingesteld: vul onder Instellingen > Systeem een meldadres, webhook of heartbeat in.'], 422);
        }
        $parts = [];
        foreach (self::LABELS as $channel => $label) {
            $parts[] = $label.' '.match ($outcome[$channel]) {
                true => 'gelukt',
                false => 'mislukt',
                null => 'niet ingesteld',
            };
        }
        $message = 'Testmelding: '.implode(', ', $parts).'.';

        return in_array(false, $outcome, true)
            ? response()->json(['message' => $message.' Zie Beheer > Logboek voor de reden.'], 422)
            : response()->json(['message' => $message]);
    }
}
