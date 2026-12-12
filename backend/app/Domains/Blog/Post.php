<?php

namespace App\Domains\Blog;

use App\Domains\Redirects\OwnsPublicPath;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A blog post on /<slug>/ (table posts, migration 0018). The columns hold the published state; the concept being
 * edited is `draft` (see PostState), guarded by `draft_version`. A published post with `published_at` in the future is
 * scheduled and appears on the site at that moment.
 *
 * @property string $id
 * @property int|null $legacy_post
 * @property string $slug
 * @property string $title
 * @property string $intro
 * @property string $excerpt
 * @property string|null $image_media_id
 * @property list<array<mixed>> $blocks
 * @property string $seo_title
 * @property string $seo_description
 * @property string $body_html
 * @property Carbon|null $published_at
 * @property bool $published
 * @property bool $featured
 * @property bool $managed_in_crm
 * @property array<string, mixed>|null $draft
 * @property int $draft_version
 * @property string|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Post extends Model
{
    use HasUuids;
    use OwnsPublicPath;

    protected $table = 'posts';

    /** @var list<string> */
    protected $fillable = ['slug', 'title'];

    /** @var array<string, mixed> */
    protected $attributes = ['intro' => '', 'excerpt' => '', 'blocks' => '[]', 'seo_title' => '', 'seo_description' => '',
        'body_html' => '', 'published' => false, 'featured' => false, 'managed_in_crm' => false, 'draft_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['legacy_post' => 'integer', 'blocks' => 'array', 'draft' => 'array', 'published_at' => 'datetime',
            'published' => 'boolean', 'featured' => 'boolean', 'managed_in_crm' => 'boolean', 'draft_version' => 'integer'];
    }

    /** The blog overview on the site; where the address of a deleted post leads. */
    public const OVERVIEW = '/blog/';

    /**
     * The address of a post on the public site.
     */
    public static function publicPath(string $slug): string
    {
        return '/'.$slug.'/';
    }

    /**
     * The posts visitors can see: published and the post date reached (a later date is scheduled).
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('published', true)
            ->where(fn (Builder $when) => $when->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    /**
     * Whether the post may go online: it was published in the CRM once, or it has content from the import.
     */
    public function hasPublication(): bool
    {
        return $this->managed_in_crm || $this->blocks !== [] || $this->body_html !== '';
    }

    /**
     * Published with a post date still to come.
     */
    public function isScheduled(): bool
    {
        return $this->published && $this->published_at !== null && $this->published_at->isFuture();
    }

    public function ownPublicPath(): string
    {
        return self::publicPath($this->slug);
    }

    /**
     * A scheduled post is not visible before its date, so an old redirect on its address keeps working until then;
     * from that date the site serves the post itself before looking at redirects (public routes, 2.A9).
     */
    public function isOnPublicSite(): bool
    {
        return $this->published && ! $this->isScheduled();
    }
}
