<?php

namespace App\Domains\ParticipantLists;

use App\Domains\Bookings\BookingDirectory;
use App\Domains\Persons\PersonBlock;
use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The Excel file (.xlsx) of a participant list: sheet "Deelnemers" (one row per booking that is not cancelled, sorted
 * by name) and sheet "Over deze lijst" (trip, moment, maker, included categories, confidentiality note). A trip
 * leader gets the limited list: name, mobile and e-mail (plus categories they may choose).
 *
 * @phpstan-import-type BookingRow from BookingDirectory
 */
final class ParticipantWorkbook
{
    private const LIMITED = ['Nr.', 'Achternaam', 'Roepnaam', 'Voornamen', 'Mobiel', 'E-mailadres'];

    private const ALL = ['Nr.', 'Referentie', 'Status', 'Aangemeld op', 'Achternaam', 'Roepnaam', 'Voornamen', 'Geslacht',
        'E-mailadres', 'Mobiel', 'Telefoon', 'Straat en huisnummer', 'Postcode', 'Woonplaats', 'Beroep', 'Reist samen met',
        'Eerder mee geweest', 'Creditcard', 'Wil chauffeur zijn', 'Eerder chauffeur', 'Chauffeur wanneer', 'Betaalkeuze'];

    private const LABELS = [
        'gender' => ['man' => 'Man', 'vrouw' => 'Vrouw'],
        'document_type' => ['paspoort' => 'Paspoort', 'id-kaart' => 'ID-kaart', 'aanvragen' => 'Moet nog worden aangevraagd'],
        'payment_choice' => ['aanbetaling' => 'Aanbetaling', 'totaal' => 'Totaalbedrag'],
    ];

    /**
     * Writes the workbook to a new temporary file and returns its path; the caller removes it after sending.
     *
     * @param  array{id: string, title: string, code: string|null, departure_date: string}  $trip
     * @param  list<BookingRow>  $rows
     * @param  array<string, array{plain: array<string, string>, blocks: array<string, array<string, string>|string|null>}>  $persons
     * @param  list<ParticipantCategory>  $categories
     */
    public function write(array $trip, array $rows, array $persons, array $categories, string $madeBy, bool $limited, CarbonImmutable $now): string
    {
        $path = tempnam(sys_get_temp_dir(), 'deelnemers-');
        if ($path === false) {
            throw new \RuntimeException('No temporary file for the export.');
        }
        try {
            usort($rows, fn (array $left, array $right): int => $this->sortKey($left, $persons) <=> $this->sortKey($right, $persons));

            $extra = array_merge(...array_map(fn (ParticipantCategory $category): array => $category->columns(), $categories));
            $table = [];
            foreach ($rows as $index => $row) {
                $table[] = $this->row($index + 1, $row, $persons[$row['person_id']] ?? ['plain' => [], 'blocks' => []], $extra, $limited);
            }
            $header = array_merge($limited ? self::LIMITED : self::ALL, array_map(fn (array $column): string => $column[0], $extra));

            $bold = (new Style)->withFontBold(true);
            $writer = new Writer;
            $writer->openToFile($path);
            $this->sheet($writer, 'Deelnemers', $bold, [$header, ...$table], true);
            $this->sheet($writer, 'Over deze lijst', $bold, [
                ['Onderdeel', 'Waarde'],
                ['Reis', $trip['title']],
                ['Reiscode', $trip['code'] ?? ''],
                ['Vertrek', $this->date($trip['departure_date'])],
                ['Aantal deelnemers', count($rows)],
                ['Gemaakt op', $now->setTimezone('Europe/Amsterdam')->format('d-m-Y H:i')],
                ['Gemaakt door', $madeBy],
                ['Soort lijst', $limited ? 'Reisleider (naam, mobiel en e-mail)' : 'Volledig'],
                ['Bijzondere gegevens', $categories === [] ? 'geen' : implode('; ', array_map(fn (ParticipantCategory $category): string => $category->label(), $categories))],
                ['Let op', $categories === []
                    ? 'Vertrouwelijk: persoonsgegevens. Niet doorsturen en na de reis verwijderen.'
                    : 'Vertrouwelijk: deze lijst bevat bijzondere of identiteitsgegevens. Niet doorsturen en na de reis verwijderen.'],
                ['Niet in de lijst', 'Geannuleerde aanmeldingen'],
            ], false);
            $writer->close();

        } catch (\Throwable $failure) {
            // A half-written file with personal data must not stay in the temp folder.
            @unlink($path);

            throw $failure;
        }

        return $path;
    }

    /**
     * @param  BookingRow  $row
     * @param  array<string, array{plain: array<string, string>}>  $persons
     * @return array{0: string, 1: string, 2: string}
     */
    private function sortKey(array $row, array $persons): array
    {
        $plain = $persons[$row['person_id']]['plain'] ?? [];

        return [mb_strtolower($plain['last_name'] ?? ''), mb_strtolower($plain['first_names'] ?? ''), $row['id']];
    }

    /**
     * @param  BookingRow  $row
     * @param  array{plain: array<string, string>, blocks: array<string, array<string, string>|string|null>}  $person
     * @param  list<array{0: string, 1: PersonBlock, 2: string, 3: string}>  $extra
     * @return list<string|int>
     */
    private function row(int $number, array $row, array $person, array $extra, bool $limited): array
    {
        $base = $this->baseColumns($number, $row, $person['plain']);
        $values = $limited ? array_map(fn (string $label): string|int => $base[$label], self::LIMITED) : array_values($base);
        foreach ($extra as [, $block, $field, $kind]) {
            $opened = $person['blocks'][$block->value] ?? null;
            if ($opened === null) {
                $values[] = '';
            } elseif (is_string($opened)) {
                $values[] = $opened;
            } else {
                $value = $opened[$field] ?? '';
                $values[] = match ($kind) {
                    'date' => $this->date($value),
                    'document' => self::LABELS['document_type'][$value] ?? $value,
                    default => $value,
                };
            }
        }

        return $values;
    }

    /**
     * @param  BookingRow  $row
     * @param  array<string, string>  $plain
     * @return array<string, string|int>
     */
    private function baseColumns(int $number, array $row, array $plain): array
    {
        $yes = fn (bool $value): string => $value ? 'ja' : 'nee';
        $status = $row['status'];
        $created = $row['created_at'];

        return [
            'Nr.' => $number,
            'Referentie' => $row['reference'],
            'Status' => $status->label(),
            'Aangemeld op' => CarbonImmutable::instance($created)->setTimezone('Europe/Amsterdam')->format('d-m-Y'),
            'Achternaam' => $plain['last_name'] ?? '',
            'Roepnaam' => $plain['call_name'] ?? '',
            'Voornamen' => $plain['first_names'] ?? '',
            'Geslacht' => self::LABELS['gender'][$plain['gender'] ?? ''] ?? ($plain['gender'] ?? ''),
            'E-mailadres' => $plain['email'] ?? '',
            'Mobiel' => $plain['mobile'] ?? '',
            'Telefoon' => $plain['phone'] ?? '',
            'Straat en huisnummer' => $plain['street'] ?? '',
            'Postcode' => $plain['postal_code'] ?? '',
            'Woonplaats' => $plain['city'] ?? '',
            'Beroep' => $plain['occupation'] ?? '',
            'Reist samen met' => $row['travel_with'],
            'Eerder mee geweest' => $yes($row['earlier_trip']),
            'Creditcard' => $yes($row['credit_card']),
            'Wil chauffeur zijn' => $yes($row['driver_interest']),
            'Eerder chauffeur' => $yes($row['driver_before']),
            'Chauffeur wanneer' => $row['driver_when'],
            'Betaalkeuze' => self::LABELS['payment_choice'][$row['payment_choice']] ?? $row['payment_choice'],
        ];
    }

    /**
     * @param  list<list<string|int>>  $rows
     */
    private function sheet(Writer $writer, string $name, Style $bold, array $rows, bool $first): void
    {
        $sheet = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName($name);
        $sheet->setSheetView((new SheetView)->withFreezeRow(2));
        foreach ($rows as $index => $values) {
            $writer->addRow($index === 0 ? Row::fromValuesWithStyle($values, $bold) : Row::fromValues($values));
        }
    }

    private function date(string $value): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match) === 1 ? $match[3].'-'.$match[2].'-'.$match[1] : $value;
    }
}
