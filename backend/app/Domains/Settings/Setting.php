<?php

namespace App\Domains\Settings;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A stored setting value (only settings that differ from their default have a row). Read and write through
 * SettingsService, never directly: that keeps secrets encrypted, the cache fresh and the audit complete.
 *
 * @property string $id
 * @property string $key
 * @property mixed $value
 * @property string|null $updated_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Setting extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $fillable = ['key', 'value', 'updated_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
