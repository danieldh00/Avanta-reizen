<?php

namespace App\Domains\Persons;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use App\Support\Vault\VaultException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * GET /api/deelnemers/{person}/inzage.xlsx: everything the CRM keeps of a person, for an inspection request (rights
 * deelnemers and avg, at most 20 per 10 minutes). Sealed blocks only with their own right. The export is audited
 * before the file is written (with the blocks it contains, never values), so an export that cannot be audited is
 * not sent.
 */
class ExportPersonController
{
    public function __invoke(
        Request $request,
        Person $person,
        AuditLog $audit,
        InspectionSheets $sheets,
        PersonInspectionWorkbook $workbook,
    ): BinaryFileResponse {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);

        $blocks = [];
        $included = [];
        foreach (PersonBlock::cases() as $block) {
            if (! $viewer->hasGlobalPermission($block->permission())) {
                $blocks[$block->value] = PersonInspectionWorkbook::NO_RIGHT;

                continue;
            }
            try {
                $blocks[$block->value] = $person->block($block);
                if ($person->hasBlock($block)) {
                    $included[] = $block->slug();
                }
            } catch (VaultException) {
                $blocks[$block->value] = PersonInspectionWorkbook::UNREADABLE;
            }
        }

        $audit->record('person.inspection_exported', $viewer->id, $person, ['blocks' => implode(',', $included)]);
        $now = CarbonImmutable::now();
        $path = $workbook->write($person, $blocks, $sheets->for($person), $viewer->name, $now);

        return response()->download($path, 'inzage-deelnemer-'.substr($person->id, 0, 8).'-'.$now->setTimezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ])->deleteFileAfterSend();
    }
}
