<?php

namespace App\Domains\Audit;

use App\Domains\Identity\UserDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * GET /api/auditlog.xlsx: the audit log with the same filters as the list, as Excel. Never a silently incomplete file:
 * above the maximum the answer is 422 and the user narrows the period or filters. The export itself is audited first,
 * so an export that cannot be audited is not sent.
 */
class ExportAuditLogController
{
    /** At most this many rows per export. */
    public const MAX_ROWS = 50_000;

    public function __invoke(
        AuditFilterRequest $request,
        AuditEntryPresenter $presenter,
        AuditLabels $labels,
        UserDirectory $users,
        AuditLog $auditLog,
        AuditWorkbook $workbook,
    ): BinaryFileResponse {
        $query = $request->apply(AuditEntry::query()->select(AuditEntryPresenter::COLUMNS));
        // Is there a row past the maximum? Stops reading there instead of counting the whole selection.
        if ((clone $query)->offset(self::MAX_ROWS)->limit(1)->exists()) {
            throw ValidationException::withMessages([
                'van' => 'Deze selectie heeft meer dan '.number_format(self::MAX_ROWS, 0, ',', '.').' regels. Kies een kortere periode of een filter.',
            ]);
        }

        $actorId = $this->actorId($request);
        $filterActor = $request->actorId();
        $names = $users->namesFor([$actorId, $filterActor]);
        $filters = $request->describe($labels, $filterActor === null ? null : ($names[$filterActor] ?? null));
        // Everything up to now; the entry of this export and later entries stay out, so the chunks do not shift.
        $query->where('occurred_at', '<=', CarbonImmutable::now());
        $entry = $auditLog->record('audit.exported', $actorId, null, ['filters' => $this->filterSummary($filters)]);
        $query->where('id', '!=', $entry->id)->orderByDesc('occurred_at')->orderByDesc('id');

        // One query for the names per chunk of 1000 entries, never one per entry.
        $rows = (function () use ($query, $presenter): \Generator {
            $page = 1;
            do {
                $chunk = (clone $query)->forPage($page++, 1000)->get();
                yield from $presenter->present($chunk->all());
            } while ($chunk->count() === 1000);
        })();
        $now = CarbonImmutable::now();
        $path = $workbook->write($rows, $filters, $names[$actorId] ?? '', $now);

        return response()->download($path, 'auditlog-'.$now->setTimezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ])->deleteFileAfterSend();
    }

    /**
     * @param  list<array{string, string}>  $filters
     */
    private function filterSummary(array $filters): string
    {
        $chosen = array_filter($filters, fn (array $filter): bool => ! in_array($filter[1], ['Alle', 'begin', 'nu', 'geen'], true));

        return $chosen === [] ? 'geen' : implode(', ', array_map(fn (array $filter): string => $filter[0], $chosen));
    }

    private function actorId(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : '';
    }
}
