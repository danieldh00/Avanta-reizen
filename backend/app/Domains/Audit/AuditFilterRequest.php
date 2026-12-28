<?php

namespace App\Domains\Audit;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Filters of the audit log, shared by the list and the export: user (`gebruiker`, a user id or `systeem` for entries
 * without a user), action (`actie`), kind of subject (`soort`), subject id (`record`) and a period of calendar days in
 * Amsterdam (`van`, `tot`, both inclusive), plus a free search (`zoek`) in the action (technical name and Dutch label), the record id
 * and the metadata (which only holds ids and reasons).
 */
class AuditFilterRequest extends FormRequest
{
    /** Value of `gebruiker` for entries without a user (system, failed login of an unknown address, erased user). */
    public const SYSTEM_ACTOR = 'systeem';

    private const TIMEZONE = 'Europe/Amsterdam';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'gebruiker' => ['nullable', 'string', 'regex:/^(systeem|[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})$/i'],
            'actie' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9_.]+$/'],
            'soort' => ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\\\\]+$/'],
            'record' => ['nullable', 'uuid'],
            'van' => ['nullable', 'date_format:Y-m-d'],
            'tot' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:van'],
            'zoek' => ['nullable', 'string', 'max:100'],
            'pagina' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['gebruiker' => 'gebruiker', 'actie' => 'actie', 'soort' => 'soort record', 'record' => 'record', 'van' => 'van', 'tot' => 'tot en met'];
    }

    /**
     * Applies the validated filters to a query on the audit log.
     *
     * @param  Builder<AuditEntry>  $query
     * @return Builder<AuditEntry>
     */
    public function apply(Builder $query): Builder
    {
        $actor = $this->text('gebruiker');
        if ($actor === self::SYSTEM_ACTOR) {
            $query->whereNull('actor_id');
        } elseif ($actor !== null) {
            $query->where('actor_id', mb_strtolower($actor));
        }
        foreach (['actie' => 'action', 'soort' => 'subject_type', 'record' => 'subject_id'] as $field => $column) {
            $value = $this->text($field);
            if ($value !== null) {
                $query->where($column, $field === 'record' ? mb_strtolower($value) : $value);
            }
        }
        $search = $this->text('zoek');
        if ($search !== null && trim($search) !== '') {
            $pattern = '%'.addcslashes(trim($search), '%_\\').'%';
            // The screen shows Dutch labels, so the search has to find those as well.
            $actions = app(AuditLabels::class)->actionsLike(trim($search));
            $query->where(fn (Builder $inner) => $inner->where('action', 'ilike', $pattern)
                ->orWhereIn('action', $actions)
                ->orWhereRaw('subject_id::text ilike ?', [$pattern])
                ->orWhereRaw('metadata::text ilike ?', [$pattern]));
        }
        $from = $this->text('van');
        if ($from !== null) {
            $query->where('occurred_at', '>=', CarbonImmutable::parse($from, self::TIMEZONE)->startOfDay()->utc());
        }
        $to = $this->text('tot');
        if ($to !== null) {
            $query->where('occurred_at', '<', CarbonImmutable::parse($to, self::TIMEZONE)->addDay()->startOfDay()->utc());
        }

        return $query;
    }

    /**
     * The chosen filters as label and value, for the "Over deze export" sheet.
     *
     * @return list<array{string, string}>
     */
    public function describe(AuditLabels $labels, ?string $actorName): array
    {
        $actor = $this->text('gebruiker');
        $kind = $this->text('soort');

        return [
            ['Gebruiker', match (true) {
                $actor === null => 'Alle',
                $actor === self::SYSTEM_ACTOR => 'Systeem of onbekend',
                default => $actorName ?? $actor,
            }],
            ['Actie', ($action = $this->text('actie')) === null ? 'Alle' : $labels->action($action)],
            ['Soort record', $kind === null ? 'Alle' : (string) $labels->subjectLabel($kind)],
            ['Record', $this->text('record') ?? 'Alle'],
            ['Zoekterm', $this->text('zoek') ?? 'geen'],
            ['Van', $this->text('van') ?? 'begin'],
            ['Tot en met', $this->text('tot') ?? 'nu'],
        ];
    }

    /** The chosen user id, if the filter is a real user. */
    public function actorId(): ?string
    {
        $actor = $this->text('gebruiker');

        return $actor === null || $actor === self::SYSTEM_ACTOR ? null : mb_strtolower($actor);
    }

    public function page(): int
    {
        return max(1, $this->integer('pagina', 1));
    }

    private function text(string $field): ?string
    {
        $value = $this->validated($field);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
