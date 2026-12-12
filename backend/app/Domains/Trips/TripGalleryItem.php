<?php

namespace App\Domains\Trips;

use Illuminate\Database\Eloquent\Model;

/**
 * One photo in the gallery of a trip (table trip_gallery): the trip, the library id and the position.
 *
 * @property string $trip_id
 * @property string $media_id
 * @property int $position
 */
class TripGalleryItem extends Model
{
    protected $table = 'trip_gallery';

    public $incrementing = false;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['trip_id', 'media_id', 'position'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
