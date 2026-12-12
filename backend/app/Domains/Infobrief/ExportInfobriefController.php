<?php

namespace App\Domains\Infobrief;

use App\Domains\Audit\AuditLog;
use App\Domains\Trips\TripDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * GET /api/infobrieven/{infobrief}.xlsx: the sending overview (who, role, state, time, note) as an Excel file. Names
 * only, no addresses. The export is audited.
 */
class ExportInfobriefController
{
    public function __invoke(Request $request, string $infobrief, InfobriefPresenter $presenter, TripDirectory $trips, AuditLog $audit): BinaryFileResponse
    {
        $model = Infobrief::query()->findOrFail($infobrief);
        $recipients = $presenter->stored($model);
        $audit->record('infobrief.exported', InfobriefController::actor($request), $model, ['trip_id' => $model->trip_id]);

        $path = tempnam(sys_get_temp_dir(), 'infobrief-');
        if ($path === false) {
            throw new \RuntimeException('No temporary file for the export.');
        }
        $bold = (new Style)->withFontBold(true);
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Verzendoverzicht')->setSheetView((new SheetView)->withFreezeRow(2));
        $writer->addRow(Row::fromValuesWithStyle(['Naam', 'Rol', 'Status', 'Verzonden op', 'Opmerking'], $bold));
        foreach ($recipients as $recipient) {
            $sentAt = $recipient['sent_at'] === null ? '' : CarbonImmutable::parse($recipient['sent_at'])->setTimezone('Europe/Amsterdam')->format('d-m-Y H:i');
            $writer->addRow(Row::fromValues([$recipient['name'], $recipient['role'] === RecipientRole::Guardian ? 'Ouder of voogd' : 'Deelnemer',
                $recipient['status']->label(), $sentAt, $recipient['note']]));
        }
        $writer->addNewSheetAndMakeItCurrent()->setName('Over deze infobrief');
        $count = fn (RecipientStatus $status): int => count(array_filter($recipients, fn (array $recipient): bool => $recipient['status'] === $status));
        $trip = $trips->summariesFor([$model->trip_id])[$model->trip_id] ?? null;
        foreach ([['Onderdeel', 'Waarde'], ['Onderwerp', $model->subject], ['Reis', $trip['title'] ?? ''],
            ['Status', $model->status->label()], ['Verzonden', $count(RecipientStatus::Sent)], ['Mislukt', $count(RecipientStatus::Failed)],
            ['Niet zeker verzonden', $count(RecipientStatus::Uncertain)], ['Overgeslagen', $count(RecipientStatus::Skipped)],
            ['Gemaakt op', CarbonImmutable::now()->setTimezone('Europe/Amsterdam')->format('d-m-Y H:i')]] as $index => $values) {
            $writer->addRow($index === 0 ? Row::fromValuesWithStyle($values, $bold) : Row::fromValues($values));
        }
        $writer->close();

        return response()->download($path, 'infobrief-'.CarbonImmutable::now()->setTimezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ])->deleteFileAfterSend();
    }
}
