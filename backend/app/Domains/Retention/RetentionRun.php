<?php

namespace App\Domains\Retention;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One clean-up round: trigger (schedule or manual), who started it by hand, when, and the count per rule.
 *
 * @property string $id
 * @property string $trigger
 * @property string|null $actor_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $finished_at
 * @property array<string, int> $counts
 * @property bool $failed
 */
class RetentionRun extends Model
{
    use HasUuids;

    public const TRIGGER_SCHEDULE = 'schedule';

    public const TRIGGER_MANUAL = 'manual';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['trigger', 'actor_id', 'started_at', 'finished_at', 'counts', 'failed'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'counts' => 'array',
            'failed' => 'boolean',
        ];
    }
}
