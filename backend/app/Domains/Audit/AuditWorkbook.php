<?php

namespace App\Domains\Audit;

use App\Support\Spreadsheet\Workbook;
use Carbon\CarbonImmutable;

/**
 * The Excel file (.xlsx, never CSV) of an audit log export: sheet "Auditlog" with a bold, frozen header row and a
 * filter, and sheet "Over deze export" with who exported when and with which filters. Times in Europe/Amsterdam.
 */
class AuditWorkbook
{
    private const TIMEZONE = 'Europe/Amsterdam';

    private const HEADERS = ['Tijdstip', 'Gebruiker', 'Actie', 'Soort record', 'Record', 'IP-reeks', 'Details', 'Actiecode'];

    /**
     * Writes the workbook to a new temporary file and returns its path; the caller removes it after sending.
     *
     * @param  iterable<array{occurred_at: string, action: string, action_label: string, actor_name: string|null, actor_id: string|null, subject_label: string|null, subject_id: string|null, ip: string|null, details: string}>  $rows
     * @param  list<array{string, string}>  $filters
     */
    public function write(iterable $rows, array $filters, string $exportedBy, CarbonImmutable $now): string
    {
        return Workbook::write('auditlog', function (Workbook $workbook) use ($rows, $filters, $exportedBy, $now): void {
            $count = $workbook->sheet('Auditlog', self::HEADERS, $this->rows($rows), [0 => 'dd-mm-yyyy hh:mm:ss']);
            $workbook->sheet('Over deze export', ['Over deze export', ''], [
                ['Geëxporteerd door', $exportedBy],
                ['Geëxporteerd op', $now->setTimezone(self::TIMEZONE)->format('d-m-Y H:i')],
                ['Aantal regels', $count],
                ['', ''],
                ['Filters', ''],
                ...$filters,
                ['', ''],
                ['Let op', 'Het auditlog bevat geen waarden of persoonsgegevens; het IP-adres alleen ingekort.'],
            ], filter: false);
        });
    }

    /**
     * @param  iterable<array{occurred_at: string, action: string, action_label: string, actor_name: string|null, actor_id: string|null, subject_label: string|null, subject_id: string|null, ip: string|null, details: string}>  $rows
     * @return \Generator<int, list<\DateTimeImmutable|string>>
     */
    private function rows(iterable $rows): \Generator
    {
        foreach ($rows as $row) {
            yield [
                $this->localTime($row['occurred_at']),
                $row['actor_name'] ?? ($row['actor_id'] === null ? 'Systeem of onbekend' : 'Verwijderde gebruiker'),
                $row['action_label'],
                $row['subject_label'] ?? '',
                $row['subject_id'] ?? '',
                $row['ip'] ?? '',
                $row['details'],
                $row['action'],
            ];
        }
    }

    /** The moment as a date-time in Amsterdam, for a real date cell in Excel. */
    private function localTime(string $iso): \DateTimeImmutable
    {
        $local = CarbonImmutable::parse($iso)->setTimezone(self::TIMEZONE);

        // Excel has no time zones: write the Amsterdam wall-clock time.
        return new \DateTimeImmutable($local->format('Y-m-d H:i:s'));
    }
}
