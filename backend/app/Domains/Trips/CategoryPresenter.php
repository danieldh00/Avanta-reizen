<?php

namespace App\Domains\Trips;

/**
 * The JSON shape of a trip category: explicitly chosen fields only.
 */
final class CategoryPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(TripCategory $category): array
    {
        $photoCount = $category->getAttribute('photos_count');

        return [
            'id' => $category->id,
            'slug' => $category->slug,
            'name' => $category->name,
            'kind' => $category->kind->value,
            'iso_code' => $category->iso_code,
            'sort_order' => $category->sort_order,
            'show_on_home' => $category->show_on_home,
            'photo_count' => is_int($photoCount) ? $photoCount : 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(TripCategory $category): array
    {
        $image = $category->image;
        $urls = $image?->variantUrls() ?? [];

        return self::summary($category) + [
            'icon' => $category->icon,
            'intro' => $category->intro,
            'body_html' => $category->body_html,
            'image' => $image === null ? null : [
                'id' => $image->id,
                'title' => $image->title,
                'thumbnail_url' => $urls === [] ? null : reset($urls),
            ],
            'updated_at' => $category->updated_at->toIso8601String(),
        ];
    }
}
