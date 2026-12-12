<?php

namespace App\Domains\Persons;

use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The Excel file (.xlsx) of an inspection request (GDPR art. 15): sheet "Persoon" with every field, sheet
 * "Toestemmingen", the sheets of other domains (InspectionSheets) and "Over deze export". A block the exporter may
 * not see is left out with a note, so a partial export is never mistaken for a complete one.
 */
class PersonInspectionWorkbook
{
    private const TIMEZONE = 'Europe/Amsterdam';

    public const NO_RIGHT = 'Niet opgenomen: de exporteur heeft geen recht op deze gegevens; vraag de beheerder om een volledige export.';

    public const UNREADABLE = 'Niet te ontsleutelen (andere hoofdsleutel); meld dit bij de beheerder.';

    /**
     * Writes the workbook to a new temporary file and returns its path; the caller removes it after sending.
     *
     * @param  array<string, array<string, string>|string>  $blocks  block value => opened fields, or a note
     * @param  array<string, list<list<string|int|float>>>  $extraSheets
     */
    public function write(Person $person, array $blocks, array $extraSheets, string $exportedBy, CarbonImmutable $now): string
    {
        $path = tempnam(sys_get_temp_dir(), 'inzage-');
        if ($path === false) {
            throw new \RuntimeException('No temporary file for the export.');
        }
        $bold = (new Style)->withFontBold(true);
        $writer = new Writer;
        $writer->openToFile($path);

        $this->sheet($writer, 'Persoon', [40, 60], $bold, $this->personRows($person, $blocks), true);
        $consents = [['Toestemming', 'Gegeven door', 'Tekstversie', 'Gegeven', 'Ingetrokken']];
        foreach ($person->consents()->orderBy('given_at')->orderBy('id')->get() as $consent) {
            $consents[] = [
                $consent->kind->label(),
                $consent->given_by === 'ouder_voogd' ? 'Ouder of voogd' : 'Deelnemer',
                $consent->text_version,
                $this->local($consent->given_at),
                $consent->withdrawn_at === null ? '' : $this->local($consent->withdrawn_at),
            ];
        }
        $this->sheet($writer, 'Toestemmingen', [50, 18, 14, 18, 18], $bold, $consents, false);
        foreach ($extraSheets as $name => $rows) {
            $this->sheet($writer, $name, [], $bold, $rows, false);
        }
        $this->sheet($writer, 'Over deze export', [22, 90], $bold, [
            ['Over deze export', ''],
            ['Wat', 'Alle gegevens die Avanta Reizen in het CRM van deze persoon bewaart (inzageverzoek, art. 15 AVG).'],
            ['Gemaakt door', $exportedBy],
            ['Gemaakt op', $this->local($now)],
            ['Bewaartermijnen', 'Zie de privacyverklaring; bijzondere gegevens worden kort na de reis gewist, de persoon na de bewaartermijn geanonimiseerd.'],
        ], false);
        $writer->close();

        return $path;
    }

    /**
     * @param  array<string, array<string, string>|string>  $blocks
     * @return list<list<string>>
     */
    private function personRows(Person $person, array $blocks): array
    {
        $rows = [['Gegeven', 'Waarde']];
        foreach (Person::PLAIN_FIELDS as $name) {
            $rows[] = [PersonLabels::field($name), $person->plain($name)];
        }
        foreach (PersonBlock::cases() as $block) {
            $opened = $blocks[$block->value] ?? self::NO_RIGHT;
            if (is_string($opened)) {
                $rows[] = [$block->label(), $opened];

                continue;
            }
            foreach ($block->fields() as $name) {
                $rows[] = [PersonLabels::field($name), $opened[$name] ?? ''];
            }
        }
        $rows[] = ['In het CRM sinds', $this->local($person->created_at)];
        $rows[] = ['Laatste activiteit', $this->local($person->last_activity_at)];

        return $rows;
    }

    /**
     * @param  list<int>  $widths
     * @param  list<list<string|int|float>>  $rows
     */
    private function sheet(Writer $writer, string $name, array $widths, Style $bold, array $rows, bool $first): void
    {
        $sheet = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName($name);
        $sheet->setSheetView((new SheetView)->withFreezeRow(2));
        foreach ($widths as $column => $width) {
            $sheet->setColumnWidth($width, $column + 1);
        }
        foreach ($rows as $index => $values) {
            $writer->addRow($index === 0 ? Row::fromValuesWithStyle($values, $bold) : Row::fromValues($values));
        }
    }

    private function local(CarbonImmutable $moment): string
    {
        return $moment->setTimezone(self::TIMEZONE)->format('d-m-Y H:i');
    }
}
