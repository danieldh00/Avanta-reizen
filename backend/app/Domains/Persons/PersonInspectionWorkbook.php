<?php

namespace App\Domains\Persons;

use App\Support\Spreadsheet\Workbook;
use Carbon\CarbonImmutable;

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
        return Workbook::write('inzage', function (Workbook $workbook) use ($person, $blocks, $extraSheets, $exportedBy, $now): void {
            $workbook->sheet('Persoon', ['Gegeven', 'Waarde'], $this->personRows($person, $blocks));
            $consents = [];
            foreach ($person->consents()->orderBy('given_at')->orderBy('id')->get() as $consent) {
                $consents[] = [
                    $consent->kind->label(),
                    $consent->given_by === 'ouder_voogd' ? 'Ouder of voogd' : 'Deelnemer',
                    $consent->given_via === '' ? 'aanmeldformulier' : $consent->given_via,
                    $consent->text_version,
                    $this->local($consent->given_at),
                    $consent->withdrawn_at === null ? '' : $this->local($consent->withdrawn_at),
                ];
            }
            $workbook->sheet('Toestemmingen', ['Toestemming', 'Gegeven door', 'Hoe gegeven', 'Tekstversie', 'Gegeven', 'Ingetrokken'], $consents);
            foreach ($extraSheets as $name => $rows) {
                // The first row of a sheet of another domain holds its headers.
                $workbook->sheet($name, array_map(strval(...), $rows[0] ?? []), array_slice($rows, 1));
            }
            $workbook->sheet('Over deze export', ['Over deze export', ''], [
                ['Wat', 'Alle gegevens die Avanta Reizen in het CRM van deze persoon bewaart (inzageverzoek, art. 15 AVG).'],
                ['Gemaakt door', $exportedBy],
                ['Gemaakt op', $this->local($now)],
                ['Bewaartermijnen', 'Zie de privacyverklaring; bijzondere gegevens worden kort na de reis gewist, de persoon na de bewaartermijn geanonimiseerd.'],
            ], filter: false);
        });
    }

    /**
     * @param  array<string, array<string, string>|string>  $blocks
     * @return list<list<string>>
     */
    private function personRows(Person $person, array $blocks): array
    {
        $rows = [];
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

    private function local(CarbonImmutable $moment): string
    {
        return $moment->setTimezone(self::TIMEZONE)->format('d-m-Y H:i');
    }
}
