<?php

namespace App\Domains\Audit;

use App\Domains\Identity\UserDirectory;

/**
 * Turns audit entries into the rows of the screen and the export: labels instead of technical names and the user's
 * name (one query for all users of a page, no N+1). Metadata only holds ids and reasons (AuditLog::record).
 */
class AuditEntryPresenter
{
    /** Columns read from audit_log; never more. */
    public const COLUMNS = ['id', 'occurred_at', 'actor_id', 'action', 'subject_type', 'subject_id', 'ip', 'metadata'];

    public function __construct(private readonly AuditLabels $labels, private readonly UserDirectory $users) {}

    /**
     * @param  iterable<AuditEntry>  $entries
     * @return list<array{id: string, occurred_at: string, action: string, action_label: string, actor_id: string|null, actor_name: string|null, subject_type: string|null, subject_label: string|null, subject_id: string|null, ip: string|null, details: string}>
     */
    public function present(iterable $entries): array
    {
        $entries = is_array($entries) ? $entries : iterator_to_array($entries, false);
        $names = $this->users->namesFor(array_map(fn (AuditEntry $entry): ?string => $entry->actor_id, $entries));

        return array_values(array_map(fn (AuditEntry $entry): array => [
            'id' => $entry->id,
            'occurred_at' => $entry->occurred_at->toIso8601String(),
            'action' => $entry->action,
            'action_label' => $this->labels->action($entry->action),
            'actor_id' => $entry->actor_id,
            'actor_name' => $entry->actor_id === null ? null : ($names[$entry->actor_id] ?? null),
            'subject_type' => $entry->subject_type,
            'subject_label' => $this->labels->subjectLabel($entry->subject_type),
            'subject_id' => $entry->subject_id,
            'ip' => $entry->ip,
            'details' => self::details($entry->metadata),
        ], $entries));
    }

    /**
     * Metadata as one line "key: value; key: value". Only scalar values are written; nested values are skipped.
     *
     * @param  array<string, mixed>  $metadata
     */
    public static function details(array $metadata): string
    {
        $parts = [];
        foreach ($metadata as $key => $value) {
            if (is_bool($value)) {
                $value = $value ? 'ja' : 'nee';
            }
            if (is_scalar($value)) {
                $parts[] = $key.': '.$value;
            }
        }

        return implode('; ', $parts);
    }
}
