<?php

namespace App\Domains\Monitoring;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Beheer > Logboek (right "systeem"): GET /api/logboek?niveau=&zoek=&pagina= lists warnings and errors, newest first,
 * 50 per page.
 */
class LogBookController
{
    private const PER_PAGE = 50;

    /** Choices of the level filter: warning includes everything, error everything from error up. */
    private const LEVELS = ['waarschuwing' => ['warning', 'error', 'critical', 'alert', 'emergency'], 'fout' => ['error', 'critical', 'alert', 'emergency']];

    public function __invoke(Request $request): JsonResponse
    {
        $input = $request->validate([
            'niveau' => ['nullable', 'string', Rule::in(array_keys(self::LEVELS))],
            'zoek' => ['nullable', 'string', 'max:100'],
            'pagina' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        $level = is_string($input['niveau'] ?? null) ? $input['niveau'] : 'waarschuwing';
        $search = is_string($input['zoek'] ?? null) ? trim($input['zoek']) : '';
        $page = is_numeric($input['pagina'] ?? null) ? (int) $input['pagina'] : 1;

        $query = DB::table('app_logs')->whereIn('level', self::LEVELS[$level]);
        if ($search !== '') {
            $term = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $where) => $where->whereLike('message', $term)->orWhereLike('exception', $term));
        }
        $total = (clone $query)->count();
        $rows = $query->orderByDesc('logged_at')->forPage($page, self::PER_PAGE)
            ->get(['id', 'logged_at', 'level', 'message', 'exception', 'location']);

        return response()->json([
            'data' => $rows->map(fn (object $row): array => (array) $row)->values()->all(),
            'meta' => ['page' => $page, 'per_page' => self::PER_PAGE, 'total' => $total],
        ]);
    }
}
