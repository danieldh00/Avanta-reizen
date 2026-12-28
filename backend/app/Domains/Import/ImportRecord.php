<?php

namespace App\Domains\Import;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One record of the old site as the import knows it (table import_records).
 *
 * @property string $id
 * @property string $kind
 * @property string $source_key old WordPress id, or the slug when the page has none
 * @property string $record_id id of the row here; that row may be gone (deleted in the CRM)
 * @property array<string, string> $field_hashes hash per field of what the old site said; empty = not known
 * @property CarbonImmutable|null $written_at when the import last wrote the content; null = only linked
 */
class ImportRecord extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['kind', 'source_key', 'record_id', 'field_hashes', 'written_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['field_hashes' => 'array', 'written_at' => 'immutable_datetime'];
    }
}
