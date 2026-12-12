<?php

namespace App\Domains\PublicSite;

use App\Domains\Blog\Post;
use App\Domains\Pages\Page;

/**
 * Search of the public site (/api/public/zoeken): trips, blog posts and pages that match a term.
 */
final class PublicSearch
{
    public const TRIPS = 30;

    public const POSTS = 20;

    public const PAGES = 20;

    public function __construct(
        private readonly PublicTrips $trips,
        private readonly PublicBlog $blog,
    ) {}

    /**
     * @return array{trips: list<array<string, mixed>>, posts: list<array<string, mixed>>, pages: list<array{path: string, title: string, intro: string}>}
     */
    public function search(string $term): array
    {
        $pattern = '%'.addcslashes($term, '%_\\').'%';
        $posts = Post::query()->visible()
            ->where(fn ($query) => $query->where('title', 'ilike', $pattern)->orWhere('excerpt', 'ilike', $pattern))
            ->orderByDesc('published_at')->limit(self::POSTS)->get();
        $pages = Page::query()->where('published', true)->where('path', '<>', Page::HOME)
            ->where(fn ($query) => $query->where('title', 'ilike', $pattern)->orWhere('intro', 'ilike', $pattern))
            ->orderBy('title')->limit(self::PAGES)->get(['path', 'title', 'intro']);

        return [
            'trips' => $this->trips->cards(['search' => $term, 'limit' => self::TRIPS]),
            'posts' => $this->blog->teasers(array_values($posts->all())),
            'pages' => array_values($pages->map(fn (Page $page): array => ['path' => $page->path, 'title' => $page->title, 'intro' => $page->intro])->all()),
        ];
    }
}
