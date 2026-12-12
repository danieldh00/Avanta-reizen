<?php

namespace App\Domains\Guides;

use Illuminate\Database\Eloquent\Model;

/**
 * One photo in the gallery of a guide (table guide_media): the guide, the library id and the position.
 *
 * @property string $guide_id
 * @property string $media_id
 * @property int $position
 */
class GalleryItem extends Model
{
    protected $table = 'guide_media';

    public $incrementing = false;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['guide_id', 'media_id', 'position'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
