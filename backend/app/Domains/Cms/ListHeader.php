<?php

namespace App\Domains\Cms;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The header above one list page (table list_headers, migration 0015): the five rows exist from the migration on and
 * are only changed, never made or deleted.
 *
 * @property ListPage $key
 * @property string $pretitle
 * @property string $title
 * @property string $introduction
 * @property string|null $image_media_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ListHeader extends Model
{
    protected $table = 'list_headers';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = ['pretitle', 'title', 'introduction'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['key' => ListPage::class];
    }
}
