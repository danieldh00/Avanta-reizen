<?php

namespace App\Domains\Payments;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/betalingen: the payment overview (right betalingen), filtered by view and trip, 50 per page. The totals
 * (number of bookings, outstanding amount) cover the whole selection, not just the page.
 */
class ListPaymentsController
{
    private const PAGE_SIZE = 50;

    public function __invoke(Request $request, PaymentOverview $overview): JsonResponse
    {
        $view = $request->string('weergave')->value();
        $trip = $request->string('reis')->value();
        $loaded = $overview->load($view, preg_match('/^[0-9a-f-]{36}$/i', $trip) === 1 ? $trip : null);
        $page = max(1, min(10_000, $request->integer('pagina', 1)));
        $pages = max(1, (int) ceil(count($loaded['rows']) / self::PAGE_SIZE));

        return response()->json([
            'items' => array_slice($loaded['rows'], (min($page, $pages) - 1) * self::PAGE_SIZE, self::PAGE_SIZE),
            'page' => min($page, $pages),
            'pages' => $pages,
            'total' => count($loaded['rows']),
            'outstanding_cents' => $loaded['outstanding_cents'],
            'truncated' => $loaded['truncated'],
            'views' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys(PaymentOverview::VIEWS), array_values(PaymentOverview::VIEWS)),
        ]);
    }
}
