<?php

namespace App\Domains\Monitoring;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Beheer > Systeem (right "systeem"): GET /api/systeem gives the version, the software, the last migration, the last
 * round of the monitoring and the incidents; POST /api/systeem/bewaking runs a round now. No configuration details or
 * addresses.
 */
class SystemController
{
    private const CLOSED_INCIDENTS = 20;

    public function __construct(private readonly MonitorRunner $runner) {}

    public function show(): JsonResponse
    {
        $version = DB::selectOne('SHOW server_version');
        $migration = DB::table('migrations')->orderByDesc('id')->value('migration');

        return response()->json([
            'version' => config('app.version'),
            'environment' => app()->environment(),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'database' => is_object($version) && isset($version->server_version) && is_string($version->server_version) ? $version->server_version : null,
            'last_migration' => is_string($migration) ? $migration : null,
            'monitoring' => $this->runner->lastRound(),
            'incidents' => [
                'open' => $this->incidents(true),
                'closed' => $this->incidents(false),
            ],
        ]);
    }

    public function check(Request $request, AuditLog $audit): JsonResponse
    {
        $round = $this->runner->run();
        $id = $request->user()?->getAuthIdentifier();
        $audit->record('monitor.checked', is_string($id) ? $id : null);

        return response()->json(['monitoring' => $round, 'incidents' => ['open' => $this->incidents(true), 'closed' => $this->incidents(false)]]);
    }

    /**
     * @return list<array{id: string, check: string, severity: string, message: string, opened_at: string, closed_at: string|null}>
     */
    private function incidents(bool $open): array
    {
        $checks = app(MonitorChecks::class);
        $query = MonitorIncident::query();
        $query = $open ? $query->whereNull('closed_at')->orderByDesc('opened_at') : $query->whereNotNull('closed_at')->orderByDesc('closed_at')->limit(self::CLOSED_INCIDENTS);

        return array_values($query->get()->map(fn (MonitorIncident $incident): array => [
            'id' => $incident->id,
            'check' => $checks->label($incident->check_key),
            'severity' => $incident->severity,
            'message' => $incident->message,
            'opened_at' => $incident->opened_at->toIso8601String(),
            'closed_at' => $incident->closed_at?->toIso8601String(),
        ])->all());
    }
}
