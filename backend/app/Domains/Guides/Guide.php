<?php

namespace App\Domains\Guides;

use App\Domains\Redirects\OwnsPublicPath;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A guide (reisleider) with the profile for the public site (table guides, migration 0011). Photos are library ids,
 * read through MediaCatalog; the gallery is the table guide_media (ordered by position).
 *
 * @property string $id
 * @property int|null $legacy_post
 * @property string $slug
 * @property string $name
 * @property string $surname
 * @property string $city
 * @property string $since
 * @property string $quote
 * @property string $intro
 * @property string $body_html
 * @property string|null $portrait_media_id
 * @property string|null $header_media_id
 * @property string $gallery_title
 * @property string $gallery_subtitle
 * @property bool $published
 * @property int $sort_order
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Guide extends Model
{
    use HasUuids;
    use OwnsPublicPath;

    /** Refusal when someone else changed the guide after the screen loaded it (see SeenVersion). */
    public const CHANGED_MEANWHILE = 'Deze reisleider is intussen gewijzigd. Sluit het paneel en open de reisleider opnieuw om de nieuwste stand te zien.';

    protected $table = 'guides';

    /** @var list<string> */
    protected $fillable = ['slug', 'name', 'surname', 'city', 'since', 'quote', 'intro', 'body_html', 'gallery_title', 'gallery_subtitle',
        'published', 'sort_order'];

    /** @var array<string, mixed> */
    protected $attributes = ['surname' => '', 'city' => '', 'since' => '', 'quote' => '', 'intro' => '', 'body_html' => '',
        'gallery_title' => '', 'gallery_subtitle' => '', 'published' => false, 'sort_order' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['legacy_post' => 'integer', 'published' => 'boolean', 'sort_order' => 'integer'];
    }

    /**
     * The library ids of the gallery, in order.
     *
     * @return list<string>
     */
    public function galleryIds(): array
    {
        $ids = [];
        foreach (GalleryItem::query()->where('guide_id', $this->id)->orderBy('position')->pluck('media_id') as $id) {
            if (is_string($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public function ownPublicPath(): string
    {
        return '/reisleider/'.$this->slug.'/';
    }
}
