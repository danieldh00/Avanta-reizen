<?php

namespace App\Domains\Payments;

use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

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

    private const WIDTHS = [16, 28, 32, 12, 12, 18, 16, 13, 13, 13, 20, 18, 14];

    /**
     * Writes the workbook to a new temporary file and returns its path; the caller removes it after sending.
     *
     * @param  list<OverviewRow>  $rows  rows of PaymentOverview::load()
     */
    public function write(array $rows, string $viewLabel, bool $truncated, string $exportedBy, CarbonImmutable $now): string
    {
        $path = tempnam(sys_get_temp_dir(), 'betalingen-');
        if ($path === false) {
            throw new \RuntimeException('No temporary file for the export.');
        }
        $bold = (new Style)->withFontBold(true);
        $euro = (new Style)->withFormat('€ #,##0.00;[Red]-€ #,##0.00');
        $date = (new Style)->withFormat('dd-mm-yyyy');
        $writer = new Writer;
        $writer->openToFile($path);

        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Betalingen');
        $sheet->setSheetView((new SheetView)->withFreezeRow(2));
        foreach (self::WIDTHS as $column => $width) {
            $sheet->setColumnWidth($width, $column + 1);
        }
        $writer->addRow(Row::fromValuesWithStyle(self::HEADERS, $bold));
        foreach ($rows as $row) {
            $summary = $row['summary'];
            $writer->addRow(Row::fromValuesWithStyles([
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
            ], [4 => $date, 7 => $euro, 8 => $euro, 9 => $euro, 10 => $date, 11 => $date]));
        }
        $sheet->setAutoFilter(new AutoFilter(0, 1, count(self::HEADERS) - 1, count($rows) + 1));

        $about = $writer->addNewSheetAndMakeItCurrent();
        $about->setName('Over deze export');
        $about->setColumnWidth(22, 1);
        $about->setColumnWidth(60, 2);
        $writer->addRow(Row::fromValuesWithStyle(['Over deze export', ''], $bold));
        $writer->addRow(Row::fromValues(['Geëxporteerd door', $exportedBy]));
        $writer->addRow(Row::fromValues(['Geëxporteerd op', $now->setTimezone(self::TIMEZONE)->format('d-m-Y H:i')]));
        $writer->addRow(Row::fromValues(['Weergave', $viewLabel]));
        $writer->addRow(Row::fromValues(['Aantal aanmeldingen', count($rows)]));
        if ($truncated) {
            $writer->addRow(Row::fromValues(['Let op', 'Er zijn meer aanmeldingen dan hier staan (maximaal '.PaymentOverview::MAX_ROWS.'). Kies een reis om de lijst te beperken.']));
        }
        $writer->close();

        return $path;
    }

    /** A date (Y-m-d) as a real date cell, or an empty cell. */
    private function day(?string $day): \DateTimeImmutable|string
    {
        return $day === null ? '' : new \DateTimeImmutable($day.' 00:00:00');
    }
}
