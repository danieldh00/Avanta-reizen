<?php

namespace App\Domains\Blog;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One publication of a blog post (table post_revisions): the state that went online, to restore as a concept.
 *
 * @property string $id
 * @property string $post_id
 * @property int $version
 * @property string $title
 * @property string $intro
 * @property string $excerpt
 * @property string|null $image_media_id
 * @property list<array<mixed>> $blocks
 * @property string $seo_title
 * @property string $seo_description
 * @property Carbon|null $post_date
 * @property string $note
 * @property string|null $published_by
 * @property Carbon $published_at
 */
class PostRevision extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'post_revisions';

    /** @var list<string> */
    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['version' => 'integer', 'blocks' => 'array', 'post_date' => 'datetime', 'published_at' => 'datetime'];
    }
}
