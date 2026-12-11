<?php

namespace App\Domains\Audit;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One row of the append-only audit log (database trigger refuses UPDATE and DELETE). Write through AuditLog only.
 *
 * @property string $id
 * @property CarbonImmutable $occurred_at
 * @property string|null $actor_id
 * @property string $action
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string|null $ip
 * @property array<string, mixed> $metadata
 */
class AuditEntry extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'audit_log';

    /** @var list<string> */
    protected $fillable = ['actor_id', 'action', 'subject_type', 'subject_id', 'ip', 'metadata'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }
}
