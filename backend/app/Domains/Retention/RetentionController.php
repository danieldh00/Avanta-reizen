<?php

namespace App\Domains\Retention;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Instellingen > Bewaartermijnen (right "systeem"): GET /api/bewaartermijnen shows per rule what a round would clean up
 * now and the last rounds; POST /api/bewaartermijnen/opschonen runs a round at once (audit with counts only,
 * the start before anything is wiped).
 */
class RetentionController
{
    /** Rounds shown on the screen. */
    private const SHOWN_RUNS = 30;

    /** A round by hand stops after this time; PHP and nginx cut a request off at 60 seconds. The screen says what is left. */
    private const MANUAL_SECONDS = 25;

    public function __construct(private readonly RetentionRunner $runner, private readonly RetentionRules $rules) {}

    public function show(SettingsService $settings): JsonResponse
    {
        return response()->json([
            'enabled' => $settings->get(RetentionSettings::ENABLED) === true,
            'rules' => $this->runner->preview(),
            'runs' => RetentionRun::query()
                ->orderByDesc('started_at')
                ->limit(self::SHOWN_RUNS)
                ->get(['id', 'trigger', 'started_at', 'finished_at', 'counts', 'failed'])
                ->map(fn (RetentionRun $run): array => $this->present($run))
                ->values()
                ->all(),
        ]);
    }

    public function run(Request $request, AuditLog $audit): JsonResponse
    {
        $id = $request->user()?->getAuthIdentifier();
        $actorId = is_string($id) ? $id : null;
        try {
            $run = $this->runner->run(RetentionRun::TRIGGER_MANUAL, $actorId, seconds: self::MANUAL_SECONDS,
                started: function (RetentionRun $run) use ($audit, $actorId): void {
                    $audit->record('retention.started', $actorId, $run);
                });
        } catch (RetentionBusy $busy) {
            return response()->json(['message' => $busy->getMessage().' Probeer het over een paar minuten opnieuw.'], 409);
        }
        $audit->record('retention.run', $actorId, $run, ['total' => array_sum($run->counts), 'failed' => $run->failed]);

        return response()->json(['run' => $this->present($run)]);
    }

    /**
     * @return array{id: string, trigger: string, started_at: string, finished_at: string|null, failed: bool, total: int, counts: list<array{key: string, label: string, count: int}>}
     */
    private function present(RetentionRun $run): array
    {
        $labels = [];
        foreach ($this->rules->all() as $rule) {
            $labels[$rule->key()] = $rule->label();
        }
        $counts = [];
        foreach ($run->counts as $key => $count) {
            $counts[] = ['key' => (string) $key, 'label' => $labels[$key] ?? (string) $key, 'count' => (int) $count];
        }

        return [
            'id' => $run->id,
            'trigger' => $run->trigger,
            'started_at' => $run->started_at->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
            'failed' => $run->failed,
            'total' => array_sum(array_column($counts, 'count')),
            'counts' => $counts,
        ];
    }
}
