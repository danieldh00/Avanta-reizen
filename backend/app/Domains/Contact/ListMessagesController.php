<?php

namespace App\Domains\Contact;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/berichten?status=&zoek=&pagina=: contact messages, newest first, 50 per page. `zoek` holds up to five words
 * that must all occur in name, e-mail address, phone, subject or message. The counts per status follow the search,
 * not the status filter, for the chips above the list.
 */
class ListMessagesController
{
    private const PAGE_SIZE = 50;

    private const MAX_TERMS = 5;

    public function __invoke(Request $request, MessagePresenter $presenter): JsonResponse
    {
        $page = max(1, min(10_000, $request->integer('pagina', 1)));
        $status = MessageStatus::tryFrom($request->string('status')->value());
        $query = $this->searched($request->string('zoek')->limit(100, '')->value());

        $counts = (clone $query)->toBase()->selectRaw('status, count(*) AS total')->groupBy('status')->pluck('total', 'status');
        $paginator = (clone $query)->when($status !== null, fn (Builder $filtered) => $filtered->where('status', $status?->value))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(self::PAGE_SIZE, ['id', 'name', 'email', 'subject', 'status', 'trip_id', 'created_at'], page: $page);

        return response()->json([
            'items' => $presenter->summaries(array_values($paginator->items())),
            'page' => $paginator->currentPage(),
            'pages' => $paginator->lastPage(),
            'total' => $paginator->total(),
            'counts' => array_map(fn (MessageStatus $each): array => [
                'value' => $each->value, 'label' => $each->label(), 'total' => is_numeric($counts[$each->value] ?? null) ? (int) $counts[$each->value] : 0,
            ], MessageStatus::cases()),
        ]);
    }

    /**
     * @return Builder<ContactMessage>
     */
    private function searched(string $text): Builder
    {
        $query = ContactMessage::query();
        $terms = array_slice(preg_split('/\s+/u', mb_strtolower(trim($text)), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, self::MAX_TERMS);
        foreach ($terms as $term) {
            $query->whereRaw(
                "lower(name || ' ' || email || ' ' || phone || ' ' || subject || ' ' || message) LIKE ?",
                ['%'.addcslashes($term, '%_\\').'%'],
            );
        }

        return $query;
    }
}
