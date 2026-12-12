<?php

namespace App\Domains\Pages;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One publication of a page (table page_revisions): the state that went online, to restore as a concept.
 *
 * @property string $id
 * @property string $page_id
 * @property int $version
 * @property string $title
 * @property string $pretitle
 * @property string $intro
 * @property string|null $image_media_id
 * @property list<array<mixed>> $blocks
 * @property string $seo_title
 * @property string $seo_description
 * @property string $note
 * @property string|null $published_by
 * @property Carbon $published_at
 */
class PageRevision extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'page_revisions';

    /** @var list<string> */
    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['version' => 'integer', 'blocks' => 'array', 'published_at' => 'datetime'];
    }
}
