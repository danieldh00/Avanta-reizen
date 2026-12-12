<?php

namespace App\Domains\Blog;

use App\Domains\Pages\Blocks\BlockCatalog;
use Illuminate\Support\Carbon;

/**
 * The editable state of a blog post: the concept when one is open, otherwise the published columns. `post_date` is
 * an ISO 8601 moment or null (= the moment of publishing). A post from the import that was never published in the CRM
 * and has no blocks shows its imported text as one text block.
 */
final class PostState
{
    /** The fields of a state, in the order of the form. */
    public const FIELDS = ['title', 'intro', 'excerpt', 'image_media_id', 'seo_title', 'seo_description', 'post_date', 'blocks'];

    /**
     * @return array{title: string, intro: string, excerpt: string, image_media_id: string|null, seo_title: string, seo_description: string, post_date: string|null, blocks: list<array<mixed>>}
     */
    public static function editable(Post $post): array
    {
        return is_array($post->draft) ? self::fromArray($post->draft) : self::published($post);
    }

    /**
     * @return array{title: string, intro: string, excerpt: string, image_media_id: string|null, seo_title: string, seo_description: string, post_date: string|null, blocks: list<array<mixed>>}
     */
    public static function published(Post $post): array
    {
        $blocks = $post->blocks;
        if ($blocks === [] && ! $post->managed_in_crm && $post->body_html !== '') {
            $blocks = [['id' => 'b'.substr(hash('sha256', $post->body_html), 0, 12), 'type' => 'tekst',
                'data' => ['html' => $post->body_html], 'style' => BlockCatalog::defaultStyle('tekst')]];
        }

        return ['title' => $post->title, 'intro' => $post->intro, 'excerpt' => $post->excerpt,
            'image_media_id' => $post->image_media_id, 'seo_title' => $post->seo_title, 'seo_description' => $post->seo_description,
            'post_date' => $post->published_at?->toIso8601String(), 'blocks' => $blocks];
    }

    /**
     * A stored state (concept or revision) read back with safe defaults.
     *
     * @param  array<string, mixed>  $stored
     * @return array{title: string, intro: string, excerpt: string, image_media_id: string|null, seo_title: string, seo_description: string, post_date: string|null, blocks: list<array<mixed>>}
     */
    public static function fromArray(array $stored): array
    {
        $text = fn (string $key): string => is_string($stored[$key] ?? null) ? $stored[$key] : '';
        $blocks = is_array($stored['blocks'] ?? null) ? array_values(array_filter($stored['blocks'], 'is_array')) : [];
        $date = $stored['post_date'] ?? null;
        if ($date instanceof Carbon) {
            $date = $date->toIso8601String();
        }

        return ['title' => $text('title'), 'intro' => $text('intro'), 'excerpt' => $text('excerpt'),
            'image_media_id' => is_string($stored['image_media_id'] ?? null) ? $stored['image_media_id'] : null,
            'seo_title' => $text('seo_title'), 'seo_description' => $text('seo_description'),
            'post_date' => is_string($date) && $date !== '' ? $date : null, 'blocks' => $blocks];
    }
}
