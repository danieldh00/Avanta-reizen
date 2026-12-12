<?php

namespace App\Domains\Redirects;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A redirect of the public site (table redirects, migration 0018): an old path that sends visitors to a new address.
 *
 * @property string $id
 * @property string $from_path
 * @property string $to_url
 * @property int $status
 * @property string $note
 * @property int $hits
 * @property Carbon|null $last_hit_at
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Redirect extends Model
{
    use HasUuids;

    protected $table = 'redirects';

    /** @var list<string> */
    protected $fillable = ['from_path', 'to_url', 'status', 'note', 'created_by'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 301, 'note' => '', 'hits' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => 'integer', 'hits' => 'integer', 'last_hit_at' => 'datetime'];
    }
}
