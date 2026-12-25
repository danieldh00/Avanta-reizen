<?php

namespace App\Domains\Infobrief;

use App\Domains\Audit\AuditLog;
use App\Domains\Trips\TripDirectory;
use App\Support\Spreadsheet\Workbook;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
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

        $rows = array_map(fn (array $recipient): array => [
            $recipient['name'],
            $recipient['role'] === RecipientRole::Guardian ? 'Ouder of voogd' : 'Deelnemer',
            $recipient['status']->label(),
            $recipient['sent_at'] === null ? '' : CarbonImmutable::parse($recipient['sent_at'])->setTimezone('Europe/Amsterdam')->format('d-m-Y H:i'),
            $recipient['note'],
        ], $recipients);
        $count = fn (RecipientStatus $status): int => count(array_filter($recipients, fn (array $recipient): bool => $recipient['status'] === $status));
        $trip = $trips->summariesFor([$model->trip_id])[$model->trip_id] ?? null;
        $path = Workbook::write('infobrief', function (Workbook $workbook) use ($rows, $count, $trip, $model): void {
            $workbook->sheet('Verzendoverzicht', ['Naam', 'Rol', 'Status', 'Verzonden op', 'Opmerking'], $rows);
            $workbook->sheet('Over deze infobrief', ['Onderdeel', 'Waarde'], [
                ['Onderwerp', $model->subject],
                ['Reis', $trip['title'] ?? ''],
                ['Status', $model->status->label()],
                ['Verzonden', $count(RecipientStatus::Sent)],
                ['Mislukt', $count(RecipientStatus::Failed)],
                ['Niet zeker verzonden', $count(RecipientStatus::Uncertain)],
                ['Overgeslagen', $count(RecipientStatus::Skipped)],
                ['Gemaakt op', CarbonImmutable::now()->setTimezone('Europe/Amsterdam')->format('d-m-Y H:i')],
            ], filter: false);
        });

        return response()->download($path, 'infobrief-'.CarbonImmutable::now()->setTimezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ])->deleteFileAfterSend();
    }
}
