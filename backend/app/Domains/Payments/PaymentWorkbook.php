<?php

namespace App\Domains\Payments;

use App\Support\Spreadsheet\Workbook;
use Carbon\CarbonImmutable;

/**
 * @phpstan-import-type OverviewRow from PaymentOverview
 *
 * The Excel file (.xlsx, never CSV) of the payment overview: sheet "Betalingen" with a bold, frozen header row, a
 * filter, amounts as real euro cells and dates as real dates, and sheet "Over deze export" with who exported when and
 * which view. Amounts are in euros (cents / 100) so Excel can add them up.
 */
class PaymentWorkbook
{
    private const TIMEZONE = 'Europe/Amsterdam';

    private const HEADERS = ['Referentie', 'Deelnemer', 'Reis', 'Reiscode', 'Vertrek', 'Status aanmelding', 'Betaalstatus', 'Totaal', 'Betaald', 'Openstaand', 'Aanbetaling uiterlijk', 'Restant uiterlijk', 'Te laat'];

    private const EURO = '€ #,##0.00;[Red]-€ #,##0.00';

    private const DAY = 'dd-mm-yyyy';

    /**
     * Writes the workbook to a new temporary file and returns its path; the caller removes it after sending.
     *
     * @param  list<OverviewRow>  $rows  rows of PaymentOverview::load()
     */
    public function write(array $rows, string $viewLabel, bool $truncated, string $exportedBy, CarbonImmutable $now): string
    {
        return Workbook::write('betalingen', function (Workbook $workbook) use ($rows, $viewLabel, $truncated, $exportedBy, $now): void {
            $workbook->sheet('Betalingen', self::HEADERS, array_map($this->row(...), $rows),
                [4 => self::DAY, 7 => self::EURO, 8 => self::EURO, 9 => self::EURO, 10 => self::DAY, 11 => self::DAY]);
            $about = [
                ['Geëxporteerd door', $exportedBy],
                ['Geëxporteerd op', $now->setTimezone(self::TIMEZONE)->format('d-m-Y H:i')],
                ['Weergave', $viewLabel],
                ['Aantal aanmeldingen', count($rows)],
            ];
            if ($truncated) {
                $about[] = ['Let op', 'Er zijn meer aanmeldingen dan hier staan (maximaal '.PaymentOverview::MAX_ROWS.'). Kies een reis om de lijst te beperken.'];
            }
            $workbook->sheet('Over deze export', ['Over deze export', ''], $about, filter: false);
        });
    }

    /**
     * @param  OverviewRow  $row
     * @return list<\DateTimeImmutable|float|int|string>
     */
    private function row(array $row): array
    {
        $summary = $row['summary'];

        return [
            $row['reference'],
            $row['person_name'],
            $row['trip']['title'] ?? '',
            $row['trip']['code'] ?? '',
            $this->day($row['trip']['departure_date'] ?? null),
            $row['status_label'],
            $summary['state_label'],
            $summary['total_cents'] / 100,
            $summary['paid_cents'] / 100,
            $summary['balance_cents'] / 100,
            $this->day($summary['deposit_due_on']),
            $this->day($summary['balance_due_on']),
            $summary['overdue'] === '' ? '' : $summary['overdue'].' te laat',
        ];
    }

    /** A date (Y-m-d) as a real date cell, or an empty cell. */
    private function day(?string $day): \DateTimeImmutable|string
    {
        return $day === null ? '' : new \DateTimeImmutable($day.' 00:00:00');
    }
}
