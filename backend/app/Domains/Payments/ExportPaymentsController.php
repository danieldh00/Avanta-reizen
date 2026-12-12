<?php

namespace App\Domains\Payments;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * GET /api/betalingen/overzicht.xlsx: the same selection as the overview as an Excel file (right betalingen). The
 * export is audited (action and filters, no names or amounts).
 */
class ExportPaymentsController
{
    public function __invoke(Request $request, PaymentOverview $overview, PaymentWorkbook $workbook, AuditLog $audit): BinaryFileResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $view = $request->string('weergave')->value();
        $view = array_key_exists($view, PaymentOverview::VIEWS) ? $view : 'open';
        $trip = $request->string('reis')->value();
        $tripId = preg_match('/^[0-9a-f-]{36}$/i', $trip) === 1 ? $trip : null;

        $loaded = $overview->load($view, $tripId);
        $now = CarbonImmutable::now();
        $audit->record('payment.exported', $user->id, null, ['view' => $view, 'trip' => $tripId]);
        $path = $workbook->write($loaded['rows'], PaymentOverview::VIEWS[$view], $loaded['truncated'], $user->name, $now);

        return response()->download($path, 'betalingen-'.$view.'-'.$now->setTimezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ])->deleteFileAfterSend();
    }
}
