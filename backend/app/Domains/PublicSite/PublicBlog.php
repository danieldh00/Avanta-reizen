<?php

namespace App\Domains\PublicSite;

use App\Domains\Blog\Post;
use App\Domains\Blog\PostState;
use App\Domains\Cms\PostTerm;
use App\Domains\Cms\PostTermKind;
use App\Support\Html\HtmlSanitizer;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Read model of the blog (/api/public/blog): visible posts (published, date reached), terms and the featured post.
 */
final class PublicBlog
{
    public const PER_PAGE_MAX = 50;

    /** Posts shown on a category or tag page. */
    public const TERM_POSTS_MAX = 500;

    /** Bytes of text a teaser shows when a post has no summary of its own (the length the public site always used). */
    private const SUMMARY_BYTES = 197;

    public function __construct(private readonly PublicBlocks $blocks, private readonly PublicImages $images) {}

    /**
     * One page of posts, newest first.
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function posts(int $page, int $perPage): array
    {
        $total = Post::query()->visible()->count();
        $rows = Post::query()->visible()->orderByDesc('published_at')->orderBy('slug')
            ->forPage($page, $perPage)->get();

        return [
            'items' => $this->teasers(array_values($rows->all())),
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * One visible post with its blocks, photos and terms, or null.
     *
     * @return array<string, mixed>|null
     */
    public function post(string $slug): ?array
    {
        $post = Post::query()->visible()->where('slug', $slug)->first();
        if ($post === null) {
            return null;
        }

        return $this->present($post, PostState::published($post));
    }

    /**
     * A post as the editor has it: the concept when one is open. Only for the preview behind a temporary address.
     *
     * @return array<string, mixed>
     */
    public function preview(Post $post): array
    {
        return $this->present($post, PostState::editable($post));
    }

    /**
     * @param  array{title: string, intro: string, excerpt: string, image_media_id: string|null, seo_title: string, seo_description: string, post_date: string|null, blocks: list<array<mixed>>}  $state
     * @return array<string, mixed>
     */
    private function present(Post $post, array $state): array
    {
        $terms = PostTerm::query()->whereIn('id', fn (QueryBuilder $query) => $query->select('post_term_id')->from('post_term_links')->where('post_id', $post->id))
            ->orderBy('kind')->orderBy('sort_order')->orderBy('name')->get();

        return [
            'slug' => $post->slug,
            'title' => $state['title'],
            'intro' => $state['intro'],
            'excerpt' => $state['excerpt'],
            'post_date' => $state['post_date'],
            'seo_title' => $state['seo_title'],
            'seo_description' => $state['seo_description'],
            'terms' => array_values($terms->map(fn (PostTerm $term): array => ['kind' => $term->kind->value, 'slug' => $term->slug, 'name' => $term->name])->all()),
            ...$this->blocks->present($state['blocks'], $state['image_media_id']),
        ];
    }

    /**
     * The tags above the blog and the slug of the featured post ('' when there is none or it is not visible).
     *
     * @return array{tags: list<array{slug: string, name: string}>, featured_slug: string}
     */
    public function highlights(): array
    {
        $tags = PostTerm::query()->where('kind', PostTermKind::Tag)->orderBy('sort_order')->orderBy('name')
            ->limit(PostTerm::MAX_PER_KIND)->get();
        $featured = Post::query()->visible()->where('featured', true)->value('slug');

        return [
            'tags' => array_values($tags->map(fn (PostTerm $term): array => ['slug' => $term->slug, 'name' => $term->name])->all()),
            'featured_slug' => is_string($featured) ? $featured : '',
        ];
    }

    /**
     * Teasers of the visible posts with these slugs, in that order (unknown slugs are left out).
     *
     * @param  list<string>  $slugs
     * @return list<array<string, mixed>>
     */
    public function bySlugs(array $slugs): array
    {
        $wanted = array_slice(array_values(array_unique($slugs)), 0, self::TERM_POSTS_MAX);
        $posts = Post::query()->visible()->whereIn('slug', $wanted)->get()->keyBy('slug');
        $ordered = [];
        foreach ($wanted as $slug) {
            $post = $posts->get($slug);
            if ($post instanceof Post) {
                $ordered[] = $post;
            }
        }

        return $this->teasers($ordered);
    }

    /**
     * A category or tag with its visible posts, newest first, or null.
     *
     * @return array<string, mixed>|null
     */
    public function term(string $kind, string $slug): ?array
    {
        $term = PostTerm::query()->where('kind', $kind)->where('slug', $slug)->first();
        if ($term === null) {
            return null;
        }
        $posts = Post::query()->visible()
            ->whereIn('id', fn (QueryBuilder $query) => $query->select('post_id')->from('post_term_links')->where('post_term_id', $term->id))
            ->orderByDesc('published_at')->orderBy('slug')->limit(self::TERM_POSTS_MAX)->get();
        [$row] = $this->images->attach([['image' => $term->image_media_id]], ['image']);

        return [
            'kind' => $term->kind->value,
            'slug' => $term->slug,
            'name' => $term->name,
            'intro' => $term->intro,
            'image' => $row['image'],
            'items' => $this->teasers(array_values($posts->all())),
        ];
    }

    /**
     * @param  list<Post>  $posts
     * @return list<array<string, mixed>>
     */
    public function teasers(array $posts): array
    {
        $rows = array_map(fn (Post $post): array => [
            'slug' => $post->slug,
            'title' => $post->title,
            'summary' => $this->summary($post),
            'post_date' => $post->published_at?->toIso8601String(),
            'image' => $post->image_media_id,
        ], $posts);

        return $this->images->attach($rows, ['image']);
    }

    /**
     * The summary of a post: its own, or the start of its text without markup (same rules as the old site: the video
     * link and [shortcodes] left out, 197 bytes, then " ..."), so lists look the same. The text is the first text
     * block; `body_html` keeps the imported text for ever, so it only counts while the post shows it.
     */
    private function summary(Post $post): string
    {
        if ($post->excerpt !== '') {
            return $post->excerpt;
        }
        $html = (string) preg_replace('~<a [^>]*>Bekijk de video</a>~u', '', mb_substr($this->firstText($post), 0, 6000));
        $text = html_entity_decode(strip_tags((string) preg_replace('~<[^>]*(>|$)~u', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/\[[^\]]{0,40}\]/u', '', mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, 800))));
        if ($text === '') {
            return '';
        }

        return mb_strcut($text, 0, self::SUMMARY_BYTES).' ...';
    }

    /**
     * The HTML of the first block with text as the site shows it, or the introduction when there is none.
     */
    private function firstText(Post $post): string
    {
        foreach (PostState::published($post)['blocks'] as $block) {
            $html = is_array($block['data'] ?? null) ? ($block['data']['html'] ?? null) : null;
            if (is_string($html) && HtmlSanitizer::hasText($html)) {
                return $html;
            }
        }

        return e($post->intro);
    }
}
