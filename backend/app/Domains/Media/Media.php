<?php

namespace App\Domains\Media;

use App\Domains\Trips\TripCategory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

/**
 * A photo in the library. The files are on the disk "media" (see `variants`); other domains refer to a photo by its
 * id and read it through MediaCatalog, never through this model.
 *
 * @property string $id
 * @property MediaSource $source
 * @property MediaStatus $status
 * @property string $failure_reason why the upload could not be processed, for the office ('' = unknown or not failed)
 * @property string|null $legacy_url
 * @property string $title
 * @property string $alt_text
 * @property string $caption
 * @property string $photographer
 * @property int|null $width
 * @property int|null $height
 * @property int $bytes
 * @property array<int, string> $variants width => path on the disk "media"
 * @property string|null $uploaded_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Media extends Model
{
    use HasUuids;

    /** Name of the disk with the photo files. */
    public const DISK = 'media';

    /** Name of the private disk where uploads wait for the queue job. */
    public const INCOMING_DISK = 'media-incoming';

    protected $table = 'media';

    /** @var list<string> */
    protected $fillable = ['title', 'alt_text', 'caption', 'photographer'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'title' => '',
        'alt_text' => '',
        'caption' => '',
        'photographer' => '',
        'bytes' => 0,
        'variants' => '{}',
        'failure_reason' => '',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => MediaSource::class,
            'status' => MediaStatus::class,
            'variants' => 'array',
            'width' => 'integer',
            'height' => 'integer',
            'bytes' => 'integer',
        ];
    }

    /**
     * The countries shown on this photo (table media_countries, migration 0008).
     *
     * @return BelongsToMany<TripCategory, $this>
     */
    public function countries(): BelongsToMany
    {
        return $this->belongsToMany(TripCategory::class, 'media_countries', 'media_id', 'category_id');
    }

    /**
     * Public addresses of the variants, smallest first: width => URL.
     *
     * @return array<int, string>
     */
    public function variantUrls(): array
    {
        $urls = [];
        foreach ($this->variants as $width => $path) {
            $urls[$width] = Storage::disk(self::DISK)->url($path);
        }
        ksort($urls);

        return $urls;
    }
}
