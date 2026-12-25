<?php

namespace App\Domains\Cms;

use App\Domains\Redirects\OwnsPublicPath;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A category or tag of the blog (table post_terms, migration 0015). The slug is unique per kind.
 *
 * @property string $id
 * @property int|null $legacy_term
 * @property PostTermKind $kind
 * @property string $slug
 * @property string $name
 * @property string $intro
 * @property string|null $image_media_id
 * @property int $sort_order
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class PostTerm extends Model
{
    use HasUuids;
    use OwnsPublicPath;

    /** Most terms per kind; the old CRM had the same limit. */
    public const MAX_PER_KIND = 200;

    protected $table = 'post_terms';

    /** @var list<string> */
    protected $fillable = ['kind', 'slug', 'name', 'intro', 'sort_order'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => PostTermKind::class, 'sort_order' => 'integer', 'legacy_term' => 'integer'];
    }

    public function ownPublicPath(): string
    {
        return $this->kind->prefix().$this->slug.'/';
    }
}
