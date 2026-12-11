<?php

namespace App\Domains\Audit;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/auditlog: the audit log, newest first, 50 per page, with the filters of AuditFilterRequest.
 */
class ListAuditLogController
{
    private const PAGE_SIZE = 50;

    public function __invoke(AuditFilterRequest $request, AuditEntryPresenter $presenter): JsonResponse
    {
        $query = $request->apply(AuditEntry::query()->select(AuditEntryPresenter::COLUMNS))
            ->orderByDesc('occurred_at')->orderByDesc('id');
        $paginator = $query->paginate(self::PAGE_SIZE, page: $request->page());

        return response()->json([
            'items' => $presenter->present($paginator->items()),
            'page' => $paginator->currentPage(),
            'pages' => $paginator->lastPage(),
            'page_size' => self::PAGE_SIZE,
            'total' => $paginator->total(),
        ]);
    }
}
