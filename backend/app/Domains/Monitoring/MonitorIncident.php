<?php

namespace App\Domains\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An incident of the monitoring: a check that is not in order, from opened to closed. At most one open per check.
 *
 * @property string $id
 * @property string $check_key
 * @property string $severity
 * @property string $message
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable|null $notified_at
 */
class MonitorIncident extends Model
{
    use HasUuids;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['check_key', 'severity', 'message', 'opened_at', 'closed_at', 'notified_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'opened_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'notified_at' => 'immutable_datetime',
        ];
    }
}
