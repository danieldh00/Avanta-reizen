<?php

namespace App\Domains\Pages;

use App\Domains\Pages\Blocks\BlockCatalog;

/**
 * The editable state of a page: the concept when one is open, otherwise the published columns. A page from the
 * import that was never published in the CRM and has no blocks shows its imported text as one text block.
 */
final class PageState
{
    /** The fields of a state, in the order of the form. */
    public const FIELDS = ['title', 'pretitle', 'intro', 'image_media_id', 'seo_title', 'seo_description', 'blocks'];

    /**
     * @return array{title: string, pretitle: string, intro: string, image_media_id: string|null, seo_title: string, seo_description: string, blocks: list<array<mixed>>}
     */
    public static function editable(Page $page): array
    {
        $draft = $page->draft;
        if (is_array($draft)) {
            return self::fromArray($draft);
        }

        return self::published($page);
    }

    /**
     * The published columns as a state.
     *
     * @return array{title: string, pretitle: string, intro: string, image_media_id: string|null, seo_title: string, seo_description: string, blocks: list<array<mixed>>}
     */
    public static function published(Page $page): array
    {
        $blocks = $page->blocks;
        if ($blocks === [] && ! $page->managed_in_crm && $page->body_html !== '') {
            $blocks = [['id' => 'b'.substr(hash('sha256', $page->body_html), 0, 12), 'type' => 'tekst',
                'data' => ['html' => $page->body_html], 'style' => BlockCatalog::defaultStyle('tekst')]];
        }

        return ['title' => $page->title, 'pretitle' => $page->pretitle, 'intro' => $page->intro,
            'image_media_id' => $page->image_media_id, 'seo_title' => $page->seo_title,
            'seo_description' => $page->seo_description, 'blocks' => $blocks];
    }

    /**
     * A stored state (concept or revision) read back with safe defaults.
     *
     * @param  array<string, mixed>  $stored
     * @return array{title: string, pretitle: string, intro: string, image_media_id: string|null, seo_title: string, seo_description: string, blocks: list<array<mixed>>}
     */
    public static function fromArray(array $stored): array
    {
        $text = fn (string $key): string => is_string($stored[$key] ?? null) ? $stored[$key] : '';
        $blocks = is_array($stored['blocks'] ?? null) ? array_values(array_filter($stored['blocks'], 'is_array')) : [];

        return ['title' => $text('title'), 'pretitle' => $text('pretitle'), 'intro' => $text('intro'),
            'image_media_id' => is_string($stored['image_media_id'] ?? null) ? $stored['image_media_id'] : null,
            'seo_title' => $text('seo_title'), 'seo_description' => $text('seo_description'), 'blocks' => $blocks];
    }
}
