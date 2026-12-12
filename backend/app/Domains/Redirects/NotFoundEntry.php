<?php

namespace App\Domains\Redirects;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An address of the public site that was asked for and not found (table not_found_log, migration 0050).
 *
 * @property string $id
 * @property string $path
 * @property int $hits
 * @property string $referrer_host
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 */
class NotFoundEntry extends Model
{
    use HasUuids;

    /** Most rows; a full log only counts addresses it already knows. */
    public const MAX = 5000;

    /** Rows not seen for this many days make room when the log is full. */
    public const STALE_DAYS = 90;

    public $timestamps = false;

    protected $table = 'not_found_log';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['hits' => 'integer', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }
}
