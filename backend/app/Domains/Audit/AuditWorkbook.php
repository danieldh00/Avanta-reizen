<?php

namespace App\Domains\Audit;

use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The Excel file (.xlsx, never CSV) of an audit log export: sheet "Auditlog" with a bold, frozen header row and a
 * filter, and sheet "Over deze export" with who exported when and with which filters. Times in Europe/Amsterdam.
 */
class AuditWorkbook
{
    private const TIMEZONE = 'Europe/Amsterdam';

    private const HEADERS = ['Tijdstip', 'Gebruiker', 'Actie', 'Soort record', 'Record', 'IP-reeks', 'Details', 'Actiecode'];

    private const WIDTHS = [20, 26, 36, 20, 38, 18, 50, 28];

    /**
     * Writes the workbook to a new temporary file and returns its path; the caller removes it after sending.
     *
     * @param  iterable<array{occurred_at: string, action: string, action_label: string, actor_name: string|null, actor_id: string|null, subject_label: string|null, subject_id: string|null, ip: string|null, details: string}>  $rows
     * @param  list<array{string, string}>  $filters
     */
    public function write(iterable $rows, array $filters, string $exportedBy, CarbonImmutable $now): string
    {
        $path = tempnam(sys_get_temp_dir(), 'auditlog-');
        if ($path === false) {
            throw new \RuntimeException('No temporary file for the export.');
        }

        $bold = (new Style)->withFontBold(true);
        $dateStyle = (new Style)->withFormat('dd-mm-yyyy hh:mm:ss');
        $writer = new Writer;
        $writer->openToFile($path);

        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Auditlog');
        $sheet->setSheetView((new SheetView)->withFreezeRow(2));
        foreach (self::WIDTHS as $column => $width) {
            $sheet->setColumnWidth($width, $column + 1);
        }
        $writer->addRow(Row::fromValuesWithStyle(self::HEADERS, $bold));
        $count = 0;
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValuesWithStyles([
                $this->localTime($row['occurred_at']),
                $row['actor_name'] ?? ($row['actor_id'] === null ? 'Systeem of onbekend' : 'Verwijderde gebruiker'),
                $row['action_label'],
                $row['subject_label'] ?? '',
                $row['subject_id'] ?? '',
                $row['ip'] ?? '',
                $row['details'],
                $row['action'],
            ], [0 => $dateStyle]));
            $count++;
        }
        $sheet->setAutoFilter(new AutoFilter(0, 1, count(self::HEADERS) - 1, $count + 1));

        $about = $writer->addNewSheetAndMakeItCurrent();
        $about->setName('Over deze export');
        $about->setColumnWidth(22, 1);
        $about->setColumnWidth(50, 2);
        $writer->addRow(Row::fromValuesWithStyle(['Over deze export', ''], $bold));
        $writer->addRow(Row::fromValues(['Geëxporteerd door', $exportedBy]));
        $writer->addRow(Row::fromValues(['Geëxporteerd op', $now->setTimezone(self::TIMEZONE)->format('d-m-Y H:i')]));
        $writer->addRow(Row::fromValues(['Aantal regels', $count]));
        $writer->addRow(Row::fromValues(['', '']));
        $writer->addRow(Row::fromValuesWithStyle(['Filters', ''], $bold));
        foreach ($filters as [$label, $value]) {
            $writer->addRow(Row::fromValues([$label, $value]));
        }
        $writer->addRow(Row::fromValues(['', '']));
        $writer->addRow(Row::fromValues(['Let op', 'Het auditlog bevat geen waarden of persoonsgegevens; het IP-adres alleen ingekort.']));
        $writer->close();

        return $path;
    }

    /** The moment as a date-time in Amsterdam, for a real date cell in Excel. */
    private function localTime(string $iso): \DateTimeImmutable
    {
        $local = CarbonImmutable::parse($iso)->setTimezone(self::TIMEZONE);

        // Excel has no time zones: write the Amsterdam wall-clock time.
        return new \DateTimeImmutable($local->format('Y-m-d H:i:s'));
    }
}
