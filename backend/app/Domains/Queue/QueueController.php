<?php

namespace App\Domains\Queue;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Beheer > Wachtrij (right "systeem"): GET /api/wachtrij shows the counts and the failed jobs; a failed job can be
 * tried again (POST /api/wachtrij/mislukt/{id}/opnieuw) or removed (DELETE /api/wachtrij/mislukt/{id}), both in the
 * audit log. An unknown id answers 404.
 */
class QueueController
{
    public function __construct(private readonly FailedJobs $jobs, private readonly AuditLog $audit) {}

    public function index(): JsonResponse
    {
        return response()->json([
            ...$this->jobs->counts(),
            'failed_jobs' => $this->jobs->list(),
        ]);
    }

    public function retry(Request $request, string $id): Response
    {
        abort_unless($this->jobs->exists($id), 404);
        $this->jobs->retry($id);
        $this->audit->record('queue.retried', self::actor($request), null, ['job' => $id]);

        return response()->noContent();
    }

    public function forget(Request $request, string $id): Response
    {
        abort_unless($this->jobs->exists($id), 404);
        $this->jobs->forget($id);
        $this->audit->record('queue.forgotten', self::actor($request), null, ['job' => $id]);

        return response()->noContent();
    }

    private static function actor(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : null;
    }
}
