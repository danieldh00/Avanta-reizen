<?php

namespace App\Domains\ParticipantLists;

use App\Domains\Audit\AuditLog;
use App\Domains\Bookings\BookingDirectory;
use App\Domains\Identity\User;
use App\Domains\Persons\PersonExportReader;
use App\Domains\Trips\TripDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * GET /api/deelnemerslijsten/{trip}.xlsx?identiteit=1&gezondheid=1&religie=1: the participants of one departure as an
 * Excel file (right export.deelnemers). A trip of another trip leader does not exist (404); a category without the
 * right, or outside the window for a trip leader, is refused (403). At most 1000 rows (422 above), 30 exports per 10
 * minutes per user. The export is audited (a line per category) before the file is made.
 */
class DownloadParticipantListController
{
    public const MAX_ROWS = 1000;

    public function __invoke(
        Request $request,
        string $trip,
        ParticipantListAccess $access,
        BookingDirectory $bookings,
        TripDirectory $trips,
        PersonExportReader $reader,
        ParticipantWorkbook $workbook,
        AuditLog $audit,
    ): BinaryFileResponse {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);

        $allowedIds = $access->tripIds($viewer);
        $summary = ($allowedIds === null || in_array($trip, $allowedIds, true)) ? ($trips->summariesFor([$trip])[$trip] ?? null) : null;
        abort_if($summary === null, 404);

        $inWindow = $access->window()->contains($summary['departure_date'], $summary['duration_days']);
        $allowed = $access->categories($viewer, $inWindow);
        $requested = array_values(array_filter(ParticipantCategory::cases(), fn (ParticipantCategory $category): bool => $request->boolean($category->value)));
        abort_if(array_diff(array_map(fn ($c) => $c->value, $requested), array_map(fn ($c) => $c->value, $allowed)) !== [], 403, 'Je hebt geen toegang tot deze gegevens.');

        $rows = $bookings->activeForTrip($trip, self::MAX_ROWS + 1);
        abort_if(count($rows) > self::MAX_ROWS, 422, 'Deze reis heeft meer dan '.self::MAX_ROWS." deelnemers; zo'n lijst maakt het CRM niet in één keer.");

        $blocks = [];
        foreach ($requested as $category) {
            array_push($blocks, ...$category->blocks());
        }
        $persons = $reader->read(array_values(array_unique(array_column($rows, 'person_id'))), array_values(array_unique($blocks, SORT_REGULAR)), $summary['departure_date']);

        $now = CarbonImmutable::now();
        $path = $workbook->write($summary, $rows, $persons, $requested, $viewer->name, $access->isScoped($viewer), $now);
        try {
            // All audit lines or none: a failed line must not leave a line for an export that is never delivered.
            DB::transaction(function () use ($audit, $viewer, $trip, $requested): void {
                $audit->record('participant_list.exported', $viewer->id, null, ['trip_id' => $trip]);
                foreach ($requested as $category) {
                    $audit->record('participant_list.exported.'.$category->value, $viewer->id, null, ['trip_id' => $trip]);
                }
            });
        } catch (\Throwable $failure) {
            // No file with personal data left behind.
            @unlink($path);

            throw $failure;
        }
        $base = Str::slug($summary['code'] ?? $summary['title']) ?: 'reis';

        return response()->download($path, 'deelnemerslijst-'.Str::limit($base, 60, '').'-'.$now->setTimezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ])->deleteFileAfterSend();
    }
}
