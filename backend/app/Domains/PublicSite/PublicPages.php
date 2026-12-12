<?php

namespace App\Domains\PublicSite;

use App\Domains\Pages\Page;
use App\Domains\Pages\PageState;

/**
 * Read model of the pages (/api/public/paginas): only published pages, in their published state (never the concept).
 */
final class PublicPages
{
    public function __construct(private readonly PublicBlocks $blocks) {}

    /**
     * One published page on its full path (`/` is the homepage), or null.
     *
     * @return array<string, mixed>|null
     */
    public function page(string $path): ?array
    {
        $page = Page::query()->where('path', $path)->where('published', true)->first();
        if ($page === null) {
            return null;
        }
        $state = PageState::published($page);

        return [
            'path' => $page->path,
            'homepage' => $page->isHomepage(),
            'title' => $state['title'],
            'pretitle' => $state['pretitle'],
            'intro' => $state['intro'],
            'seo_title' => $state['seo_title'],
            'seo_description' => $state['seo_description'],
            ...$this->blocks->present($state['blocks'], $state['image_media_id']),
        ];
    }
}
