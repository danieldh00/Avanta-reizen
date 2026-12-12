<?php

namespace App\Domains\PublicSite;

use App\Domains\Blog\Post;
use App\Domains\Cms\PostTerm;
use App\Domains\Guides\Guide;
use App\Domains\Pages\Page;
use App\Domains\Trips\Trip;
use App\Domains\Trips\TripCategory;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Every public address for the sitemap (/api/public/sitemap): also departed trips, because their address exists.
 */
final class PublicSitemap
{
    /**
     * @return array{trips: list<string>, categories: list<string>, guides: list<string>, posts: list<array{slug: string, post_date: string|null}>, pages: list<string>, post_terms: list<array{kind: string, slug: string}>}
     */
    public function entries(): array
    {
        $today = PublicTrips::today();
        $trips = self::strings(Trip::query()->where('published', true)->orderBy('slug')->pluck('slug')->all());
        // Travel types and countries with an upcoming published trip, or with content of their own: a country without
        // either (most countries of the world) is an empty page and does not belong in the sitemap.
        $categories = self::strings(TripCategory::query()
            ->where(function ($query) use ($today): void {
                $query->whereExists(fn (QueryBuilder $upcoming) => $upcoming->select(DB::raw(1))->from('trip_category_links as link')
                    ->join('trips', 'trips.id', '=', 'link.trip_id')
                    ->whereColumn('link.category_id', 'trip_categories.id')
                    ->where('trips.published', true)->where('trips.departure_date', '>=', $today))
                    ->orWhere('intro', '<>', '')->orWhere('body_html', '<>', '')->orWhereNotNull('image_media_id');
            })->orderBy('slug')->pluck('slug')->all());
        $guides = self::strings(Guide::query()->where('published', true)->orderBy('slug')->pluck('slug')->all());
        $posts = Post::query()->visible()->orderByDesc('published_at')->orderBy('slug')->get(['slug', 'published_at']);
        $pages = self::strings(Page::query()->where('published', true)->where('path', '<>', Page::HOME)->orderBy('path')->pluck('path')->all());
        $terms = PostTerm::query()
            ->whereExists(fn (QueryBuilder $linked) => $linked->select(DB::raw(1))->from('post_term_links as link')
                ->join('posts', 'posts.id', '=', 'link.post_id')
                ->whereColumn('link.post_term_id', 'post_terms.id')
                ->where('posts.published', true)
                ->where(fn (QueryBuilder $when) => $when->whereNull('posts.published_at')->orWhere('posts.published_at', '<=', now())))
            ->orderBy('kind')->orderBy('slug')->get(['kind', 'slug']);

        return [
            'trips' => $trips,
            'categories' => $categories,
            'guides' => $guides,
            'posts' => array_values($posts->map(fn (Post $post): array => ['slug' => $post->slug, 'post_date' => $post->published_at?->toIso8601String()])->all()),
            'pages' => $pages,
            'post_terms' => array_values($terms->map(fn (PostTerm $term): array => ['kind' => $term->kind->value, 'slug' => $term->slug])->all()),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return list<string>
     */
    private static function strings(array $values): array
    {
        return array_values(array_filter($values, is_string(...)));
    }
}
