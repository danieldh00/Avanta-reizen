<?php

namespace App\Domains\Import;

use App\Domains\Audit\AuditEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Decides per record of the old site what an import run may do with the row here, and remembers what it did
 * (import_records). A row nobody touched follows the old site; a row changed in the CRM stays as it is (unless
 * --update) and the report names what changed on the old site; a row deleted in the CRM never comes back. "Changed in
 * the CRM" means: an audit entry about the row since the import last wrote it, which every change in the CRM leaves.
 */
final class ImportLedger
{
    /** Names of the source fields in the warnings; any other field is reported as "overige gegevens". */
    private const LABELS = [
        'title' => 'titel', 'name' => 'naam', 'tagline' => 'ondertitel', 'intro' => 'inleiding', 'body_html' => 'tekst',
        'departure_date' => 'vertrekdatum', 'duration_label' => 'duur', 'price_cents' => 'prijs',
        'old_price_cents' => 'oude prijs', 'offer_until' => 'aanbieding tot', 'extra_costs_cents' => 'extra kosten',
        'fully_booked' => 'volgeboekt', 'status_label' => 'statustekst', 'guaranteed' => 'gegarandeerd vertrek',
        'guide_id' => 'reisleider', 'category_ids' => 'reistypes en landen', 'gallery' => 'fotogalerij',
        'header_image' => 'kopfoto', 'image' => 'foto', 'portrait' => 'portret', 'question' => 'vraag', 'answer_html' => 'antwoord',
        'position' => 'volgorde',
    ];

    /** @var array<string, array{at: CarbonImmutable, entries: int, outcome: ImportOutcome}> per record: what decide() saw */
    private array $decisions = [];

    public function __construct(private readonly ImportReport $report, private readonly bool $update) {}

    /**
     * @param  Model|null  $existing  the row here, found by its old id or its address
     * @param  bool  $linked  whether that row already carries the old id
     * @param  bool  $adopt  an unlinked row that nobody touched is seeded content and may be filled (a country); false
     *                       for kinds where an unlinked row is always made by the office (trips, guides)
     * @param  bool  $managed  the row says itself that it belongs to the CRM (managed_in_crm, an open concept)
     */
    public function decide(ImportSource $source, ?Model $existing, bool $linked, bool $adopt = true, bool $managed = false): ImportOutcome
    {
        $record = $this->record($source);
        $seen = ['at' => CarbonImmutable::now(), 'entries' => $existing === null ? 0 : self::auditOf($existing)->count()];
        $outcome = $this->outcome($source, $record, $existing, $linked, $adopt, $managed);
        $this->decisions[self::key($source)] = [...$seen, 'outcome' => $outcome];
        $this->report->count($source->kind, $outcome->value);
        if ($outcome === ImportOutcome::Linked) {
            $this->report->warn("{$source->name} bestond hier al (in het CRM gemaakt): alleen gekoppeld aan de oude site, de inhoud is niet aangepast.", true);
        } elseif ($outcome === ImportOutcome::Kept) {
            $this->warnAboutKept($source, $record);
        }

        return $outcome;
    }

    /**
     * Call this first in the transaction that writes a row: locks the row and answers whether it is still as decide()
     * saw it. Fetching the photos takes a while; a row that was changed or deleted in the CRM meanwhile is left alone
     * (also with --update) and is counted and reported as such.
     */
    public function confirm(ImportSource $source, ?Model $existing): bool
    {
        if ($existing === null) {
            return true;
        }
        $decision = $this->decisions[self::key($source)] ?? throw new LogicException('decide() comes before confirm().');
        $current = self::lock($existing);
        if ($current !== null && self::sameColumns($current, $existing) && self::auditOf($existing)->count() === $decision['entries']) {
            return true;
        }
        $outcome = $current === null ? ImportOutcome::Deleted : ImportOutcome::Kept;
        $this->report->count($source->kind, $decision['outcome']->value, -1);
        $this->report->count($source->kind, $outcome->value);
        if ($current !== null) {
            $this->warnAboutKept($source, $this->record($source));
            $recordId = $current->getKey();
            if (is_string($recordId)) {
                $this->kept($source, $recordId);
            }
        }

        return false;
    }

    /** Locks a row for the current transaction and answers whether its columns are still as they were read. */
    public static function unchangedSinceRead(Model $existing): bool
    {
        $current = self::lock($existing);

        return $current !== null && self::sameColumns($current, $existing);
    }

    /**
     * Whether the office changed this one field of the row since the import last wrote it: an audit entry with this
     * action that names the field in "fields".
     */
    public function fieldChangedInCrm(string $kind, Model $row, string $action, string $field): bool
    {
        $writtenAt = ImportRecord::query()->where('kind', $kind)->where('record_id', $row->getKey())->first()?->written_at;

        return self::auditOf($row)->where('action', $action)
            ->when($writtenAt !== null, fn (Builder $query) => $query->where('occurred_at', '>=', $writtenAt))
            ->get(['metadata'])
            ->contains(fn (AuditEntry $entry): bool => is_string($entry->metadata['fields'] ?? null) && in_array($field, explode(',', $entry->metadata['fields']), true));
    }

    /** The id of the row a record became at an earlier run (the row may be gone by now), or null when it is new. */
    public function recordId(ImportSource $source): ?string
    {
        return $this->record($source)?->record_id;
    }

    /**
     * The rows of an earlier run whose record is no longer on the old site.
     *
     * @param  string  $keyPrefix  only records whose key starts with this
     * @param  list<string>  $keys  the keys the old site has now
     * @return list<string>
     */
    public function gone(string $kind, string $keyPrefix, array $keys): array
    {
        return array_values(ImportRecord::query()->where('kind', $kind)->whereNotIn('source_key', $keys)->get(['source_key', 'record_id'])
            ->filter(fn (ImportRecord $record): bool => str_starts_with($record->source_key, $keyPrefix))
            ->map(fn (ImportRecord $record): string => $record->record_id)->all());
    }

    /** Whether the import never recorded this row before (a row from a run before import_records existed). */
    public function isUnknown(ImportSource $source): bool
    {
        return $this->record($source) === null;
    }

    /**
     * Notes that the import wrote the content of a row; from the moment of the decision on, a change in the CRM counts.
     *
     * @param  bool  $complete  false when something could not be taken over (a photo): the next run then tries again
     */
    public function written(ImportSource $source, string $recordId, bool $complete): void
    {
        $this->store($source, ['record_id' => $recordId, 'field_hashes' => $complete ? $source->hashes() : [], 'written_at' => $this->decisions[self::key($source)]['at'] ?? CarbonImmutable::now()]);
    }

    /** Notes a row whose content stays that of the CRM: what the old site says now is what later runs compare with. */
    public function kept(ImportSource $source, string $recordId): void
    {
        $record = $this->record($source);
        if ($record === null || $record->field_hashes === []) {
            $this->store($source, ['record_id' => $recordId, 'field_hashes' => $source->hashes(), 'written_at' => null]);
        }
    }

    private function outcome(ImportSource $source, ?ImportRecord $record, ?Model $existing, bool $linked, bool $adopt, bool $managed): ImportOutcome
    {
        if ($existing === null) {
            return $record === null ? ImportOutcome::Created : ImportOutcome::Deleted;
        }
        // The CRM owns these completely; --update does not change that.
        if ($managed) {
            return ImportOutcome::Kept;
        }
        $touched = $this->touched($existing, $record);
        if (! $linked) {
            return $adopt && ! $touched ? ImportOutcome::Updated : ImportOutcome::Linked;
        }
        if ($this->update) {
            return ImportOutcome::Updated;
        }
        if ($touched) {
            return ImportOutcome::Kept;
        }

        return $record !== null && self::changes($source, $record) === [] ? ImportOutcome::Unchanged : ImportOutcome::Updated;
    }

    private function touched(Model $existing, ?ImportRecord $record): bool
    {
        if ($record !== null && $record->written_at === null) {
            return true;
        }

        return self::auditOf($existing)
            ->when($record !== null, fn ($query) => $query->where('occurred_at', '>=', $record?->written_at))
            ->exists();
    }

    /** @return Builder<AuditEntry> */
    private static function auditOf(Model $row): Builder
    {
        return AuditEntry::query()->where('subject_type', $row->getMorphClass())->where('subject_id', $row->getKey());
    }

    private static function lock(Model $row): ?Model
    {
        return $row->newQuery()->whereKey($row->getKey())->lockForUpdate()->first();
    }

    private static function sameColumns(Model $current, Model $read): bool
    {
        return $current->getRawOriginal() === $read->getRawOriginal();
    }

    private static function key(ImportSource $source): string
    {
        return $source->kind.':'.$source->key;
    }

    private function warnAboutKept(ImportSource $source, ?ImportRecord $record): void
    {
        if ($record === null || $record->field_hashes === []) {
            $this->report->warn("{$source->name} is in het CRM aangepast en blijft staan. Wat er intussen op de oude site is gewijzigd is niet bekend; vergelijk zelf.", true);

            return;
        }
        $changed = array_map(fn (string $field): string => self::LABELS[$field] ?? 'overige gegevens', self::changes($source, $record));
        if ($changed !== []) {
            $this->report->warn("{$source->name} is in het CRM aangepast en blijft staan. Op de oude site gewijzigd: ".implode(', ', array_unique($changed)).'.', true);
        }
    }

    /**
     * The fields for which the old site says something else than at the last run.
     *
     * @return list<string>
     */
    private static function changes(ImportSource $source, ImportRecord $record): array
    {
        $before = $record->field_hashes;

        return array_keys(array_filter($source->hashes(), fn (string $hash, string $field): bool => ($before[$field] ?? null) !== $hash, ARRAY_FILTER_USE_BOTH));
    }

    private function record(ImportSource $source): ?ImportRecord
    {
        return ImportRecord::query()->where('kind', $source->kind)->where('source_key', $source->key)->first();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function store(ImportSource $source, array $values): void
    {
        ImportRecord::query()->updateOrCreate(['kind' => $source->kind, 'source_key' => $source->key], $values);
    }
}
