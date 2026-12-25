<?php

namespace App\Domains\Traveller;

use App\Domains\Audit\AuditLog;
use App\Support\Spreadsheet\Workbook;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * GET /api/reiziger/gegevens.xlsx: what the traveller account holds, as an Excel file (after the code by e-mail): the
 * account and the trips. Names, addresses and special data are not in it: office manages them and gives them on request.
 */
class TravellerExportController
{
    public function __invoke(Request $request, TravellerTrips $trips, AuditLog $audit): BinaryFileResponse
    {
        $account = TravellerGuard::sessionOf($request)?->account;
        abort_if($account === null, 401);
        $audit->record('traveller.exported', $account->id);

        $local = fn (?CarbonImmutable $moment): string => $moment?->setTimezone('Europe/Amsterdam')->format('d-m-Y H:i') ?? '';
        $rows = array_map(fn (array $trip): array => [
            $trip['reference'],
            $trip['trip_title'],
            $trip['trip_code'] ?? '',
            $trip['departure_date'] === null ? '' : CarbonImmutable::parse($trip['departure_date'])->format('d-m-Y'),
            $trip['status_label'],
            $trip['payment_choice'],
            $trip['price_cents'] === null ? '' : $trip['price_cents'] / 100,
            $local(CarbonImmutable::parse($trip['booked_at'])),
        ], $trips->of($account));
        $path = Workbook::write('reiziger', function (Workbook $workbook) use ($account, $local, $rows): void {
            $workbook->sheet('Account', ['Gegeven', 'Waarde'], [
                ['E-mailadres', $account->email],
                ['Aangemaakt', $local($account->created_at)],
                ['Bevestigd', $local($account->verified_at)],
                ['Laatst ingelogd', $local($account->last_login_at)],
                ['Let op', 'Naam, adres, telefoon en bijzondere gegevens beheert kantoor en zitten niet in deze export; vraag ze op bij kantoor.'],
            ], filter: false);
            $workbook->sheet('Reizen', ['Referentie', 'Reis', 'Reiscode', 'Vertrek', 'Status', 'Betaalkeuze', 'Reissom (€)', 'Aangemeld op'], $rows);
        });

        return response()->download($path, 'mijn-gegevens-'.CarbonImmutable::now()->setTimezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ])->deleteFileAfterSend();
    }
}
