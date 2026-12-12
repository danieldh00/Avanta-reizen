<?php

namespace App\Domains\Pages;

use App\Domains\Redirects\OwnsPublicPath;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A page of the public site on its full path (table pages, migration 0018). The columns hold the published state; the
 * concept being edited is `draft` (see PageState), guarded by `draft_version`.
 *
 * @property string $id
 * @property int|null $legacy_page
 * @property string $path
 * @property string $title
 * @property string $pretitle
 * @property string $intro
 * @property string|null $image_media_id
 * @property list<array<mixed>> $blocks
 * @property string $seo_title
 * @property string $seo_description
 * @property string $body_html
 * @property bool $published
 * @property bool $managed_in_crm
 * @property array<string, mixed>|null $draft
 * @property int $draft_version
 * @property string|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Page extends Model
{
    use HasUuids;
    use OwnsPublicPath;

    /** The path of the homepage. */
    public const HOME = '/';

    protected $table = 'pages';

    /** @var list<string> */
    protected $fillable = ['path', 'title'];

    /** @var array<string, mixed> */
    protected $attributes = ['pretitle' => '', 'intro' => '', 'blocks' => '[]', 'seo_title' => '', 'seo_description' => '',
        'body_html' => '', 'published' => false, 'managed_in_crm' => false, 'draft_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['legacy_page' => 'integer', 'blocks' => 'array', 'draft' => 'array', 'published' => 'boolean',
            'managed_in_crm' => 'boolean', 'draft_version' => 'integer'];
    }

    public function isHomepage(): bool
    {
        return $this->path === self::HOME;
    }

    /**
     * Whether the page may go online: it was published in the CRM once, or it has content from the import.
     */
    public function hasPublication(): bool
    {
        return $this->managed_in_crm || $this->blocks !== [] || $this->body_html !== '';
    }

    public function ownPublicPath(): string
    {
        return $this->path;
    }
}
