<?php

namespace App\Domains\Traveller;

use App\Domains\Audit\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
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

        $path = tempnam(sys_get_temp_dir(), 'reiziger-');
        if ($path === false) {
            throw new \RuntimeException('No temporary file for the export.');
        }
        $local = fn (?CarbonImmutable $moment): string => $moment?->setTimezone('Europe/Amsterdam')->format('d-m-Y H:i') ?? '';
        $bold = (new Style)->withFontBold(true);
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Account')->setSheetView((new SheetView)->withFreezeRow(2));
        $writer->addRow(Row::fromValuesWithStyle(['Gegeven', 'Waarde'], $bold));
        foreach ([['E-mailadres', $account->email], ['Aangemaakt', $local($account->created_at)], ['Bevestigd', $local($account->verified_at)],
            ['Laatst ingelogd', $local($account->last_login_at)],
            ['Let op', 'Naam, adres, telefoon en bijzondere gegevens beheert kantoor en zitten niet in deze export; vraag ze op bij kantoor.']] as $values) {
            $writer->addRow(Row::fromValues($values));
        }
        $writer->addNewSheetAndMakeItCurrent()->setName('Reizen')->setSheetView((new SheetView)->withFreezeRow(2));
        $writer->addRow(Row::fromValuesWithStyle(['Referentie', 'Reis', 'Reiscode', 'Vertrek', 'Status', 'Betaalkeuze', 'Reissom (€)', 'Aangemeld op'], $bold));
        foreach ($trips->of($account) as $trip) {
            $writer->addRow(Row::fromValues([$trip['reference'], $trip['trip_title'], $trip['trip_code'] ?? '',
                $trip['departure_date'] === null ? '' : CarbonImmutable::parse($trip['departure_date'])->format('d-m-Y'), $trip['status_label'], $trip['payment_choice'],
                $trip['price_cents'] === null ? '' : $trip['price_cents'] / 100, $local(CarbonImmutable::parse($trip['booked_at']))]));
        }
        $writer->close();

        return response()->download($path, 'mijn-gegevens-'.CarbonImmutable::now()->setTimezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ])->deleteFileAfterSend();
    }
}
