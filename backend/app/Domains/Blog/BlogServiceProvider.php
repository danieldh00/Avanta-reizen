<?php

namespace App\Domains\Blog;

use App\Domains\Audit\AuditLabels;
use Illuminate\Support\ServiceProvider;

/**
 * Blog domain: audit labels (the throttle "pages" is shared with the pages, see PagesServiceProvider).
 */
class BlogServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels
            ->actions([
                'post.created' => 'Blogbericht aangemaakt',
                'post.draft_saved' => 'Concept van blogbericht opgeslagen',
                'post.draft_discarded' => 'Concept van blogbericht weggegooid',
                'post.revision_restored' => 'Versie van blogbericht teruggezet als concept',
                'post.published' => 'Blogbericht gepubliceerd',
                'post.moved' => 'Blogbericht kreeg een ander adres',
                'post.details_changed' => 'Categorieën, tags of uitgelicht van blogbericht gewijzigd',
                'post.online' => 'Blogbericht online gezet',
                'post.offline' => 'Blogbericht offline gezet',
                'post.deleted' => 'Blogbericht verwijderd',
            ])
            ->subject(Post::class, 'Blogbericht'));
    }
}
