<?php

namespace App\Domains\Trips;

use App\Domains\Media\Media;
use App\Domains\Redirects\OwnsPublicPath;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A travel type, destination or other category (table trip_categories, migration 0008).
 *
 * @property string $id
 * @property string $slug
 * @property string $name
 * @property CategoryKind $kind
 * @property string|null $iso_code
 * @property string $icon
 * @property string $intro
 * @property string $body_html
 * @property string|null $image_media_id
 * @property int $sort_order
 * @property bool $show_on_home
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class TripCategory extends Model
{
    use HasUuids;
    use OwnsPublicPath;

    protected $table = 'trip_categories';

    /** @var list<string> */
    protected $fillable = ['slug', 'name', 'kind', 'icon', 'intro', 'body_html', 'sort_order', 'show_on_home'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => CategoryKind::class, 'sort_order' => 'integer', 'show_on_home' => 'boolean'];
    }

    /** @return BelongsTo<Media, $this> */
    public function image(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'image_media_id');
    }

    /** @return BelongsToMany<Media, $this> */
    public function photos(): BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'media_countries', 'category_id', 'media_id');
    }

    /**
     * The address of a category on the public site (travel types, destinations and other categories alike).
     */
    public static function publicPath(string $slug): string
    {
        return '/reis-categorie/'.$slug.'/';
    }

    public function ownPublicPath(): string
    {
        return self::publicPath($this->slug);
    }
}
