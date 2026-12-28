<?php

namespace App\Domains\Trips;

use App\Domains\Redirects\OwnsPublicPath;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A trip: one departure (table trips, migration 0012). Money in cents, dates without time. The guide and the photos
 * are ids of other domains (Guides, Media), read through GuideDirectory and MediaCatalog.
 *
 * @property string $id
 * @property int|null $legacy_post
 * @property string $slug
 * @property string $title
 * @property string|null $trip_code
 * @property string $tagline
 * @property string $summary
 * @property string $body_html
 * @property Carbon $departure_date
 * @property string $duration_label
 * @property int|null $duration_days
 * @property int|null $price_cents
 * @property int|null $old_price_cents
 * @property Carbon|null $offer_until
 * @property int|null $extra_costs_cents
 * @property int|null $deposit_cents
 * @property string $price_note
 * @property string $status_label
 * @property int|null $capacity
 * @property bool $guaranteed
 * @property bool $fully_booked
 * @property bool $is_new
 * @property string|null $guide_id
 * @property string|null $hero_media_id
 * @property string|null $card_media_id
 * @property string $gallery_title
 * @property string $gallery_subtitle
 * @property bool $published
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Trip extends Model
{
    use HasUuids;
    use OwnsPublicPath;

    /** Refusal when someone else changed the trip after the screen loaded it (see SeenVersion). */
    public const CHANGED_MEANWHILE = 'Deze reis is intussen gewijzigd. Sluit het paneel en open de reis opnieuw om de nieuwste stand te zien.';

    protected $table = 'trips';

    /** The fields the form may change (the photos, gallery and categories have their own calls). */
    public const EDITABLE = ['slug', 'title', 'trip_code', 'tagline', 'summary', 'body_html', 'departure_date', 'duration_label', 'duration_days',
        'price_cents', 'old_price_cents', 'offer_until', 'extra_costs_cents', 'deposit_cents', 'price_note', 'status_label',
        'capacity', 'guaranteed', 'fully_booked', 'is_new', 'guide_id', 'gallery_title', 'gallery_subtitle', 'published'];

    /** @var list<string> */
    protected $fillable = self::EDITABLE;

    /** @var array<string, mixed> */
    protected $attributes = ['tagline' => '', 'summary' => '', 'body_html' => '', 'duration_label' => '', 'price_note' => '', 'status_label' => '',
        'gallery_title' => '', 'gallery_subtitle' => '', 'guaranteed' => false, 'fully_booked' => false, 'is_new' => false,
        'published' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'legacy_post' => 'integer',
            'departure_date' => 'date:Y-m-d',
            'offer_until' => 'date:Y-m-d',
            'duration_days' => 'integer',
            'price_cents' => 'integer',
            'old_price_cents' => 'integer',
            'extra_costs_cents' => 'integer',
            'deposit_cents' => 'integer',
            'capacity' => 'integer',
            'guaranteed' => 'boolean',
            'fully_booked' => 'boolean',
            'is_new' => 'boolean',
            'published' => 'boolean',
        ];
    }

    /** @return BelongsToMany<TripCategory, $this> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(TripCategory::class, 'trip_category_links', 'trip_id', 'category_id');
    }

    /**
     * The library ids of the gallery, in order.
     *
     * @return list<string>
     */
    public function galleryIds(): array
    {
        $ids = [];
        foreach (TripGalleryItem::query()->where('trip_id', $this->id)->orderBy('position')->pluck('media_id') as $id) {
            if (is_string($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public function ownPublicPath(): string
    {
        return '/reis/'.$this->slug.'/';
    }
}
