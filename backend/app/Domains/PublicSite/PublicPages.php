<?php

namespace App\Domains\PublicSite;

use App\Domains\Pages\Page;
use App\Domains\Pages\PageState;

/**
 * Read model of the pages (/api/public/paginas): only published pages, in their published state. The
 * concept only leaves through preview(), for a temporary address (PreviewLinks).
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

        return $this->present($page, PageState::published($page));
    }

    /**
     * A page as the editor has it: the concept when one is open. Only for the preview behind a temporary address.
     *
     * @return array<string, mixed>
     */
    public function preview(Page $page): array
    {
        return $this->present($page, PageState::editable($page));
    }

    /**
     * @param  array{title: string, pretitle: string, intro: string, image_media_id: string|null, seo_title: string, seo_description: string, blocks: list<array<mixed>>}  $state
     * @return array<string, mixed>
     */
    private function present(Page $page, array $state): array
    {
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
