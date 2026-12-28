<?php

namespace App\Domains\Media;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Where a library photo is used: trips, guides, travel types and countries, pages, blog, FAQ and the headers of the
 * list pages, also inside formatted text (its image addresses hold the id) and in the concepts of pages and posts. A read model on the tables of those domains; it never writes.
 * Older versions of a page or post do not count. A new place that stores a photo id belongs in this list.
 */
final class PhotoUsage
{
    /** Names of the list pages, by the key of their header. */
    private const LISTS = ['reis' => 'Reisaanbod', 'reisleider' => 'Reisleiders', 'blog' => 'Weblog', 'faq' => 'Veelgestelde vragen', 'aanmelden' => 'Aanmelden'];

    /**
     * The places as the office knows them, for example `reis "IJsland" (10-07-2027)`; an empty list when unused.
     *
     * @return list<string>
     */
    public function places(string $mediaId): array
    {
        $inText = '%'.$mediaId.'%';
        $trips = DB::table('trips')
            ->where(fn (Builder $any) => $any->where('hero_media_id', $mediaId)->orWhere('card_media_id', $mediaId)->orWhere('body_html', 'like', $inText)
                ->orWhereExists(fn (Builder $gallery) => $gallery->from('trip_gallery')->whereColumn('trip_id', 'trips.id')->where('media_id', $mediaId)))
            ->orderBy('departure_date')->orderBy('title')
            ->selectRaw("'reis \"' || title || '\" (' || to_char(departure_date, 'DD-MM-YYYY') || ')' AS place");
        $guides = DB::table('guides')
            ->where(fn (Builder $any) => $any->where('portrait_media_id', $mediaId)->orWhere('header_media_id', $mediaId)->orWhere('body_html', 'like', $inText)
                ->orWhereExists(fn (Builder $gallery) => $gallery->from('guide_media')->whereColumn('guide_id', 'guides.id')->where('media_id', $mediaId)))
            ->orderBy('name')->selectRaw("'reisleider ' || trim(name || ' ' || surname) AS place");
        $categories = DB::table('trip_categories')
            ->where(fn (Builder $any) => $any->where('image_media_id', $mediaId)->orWhere('body_html', 'like', $inText))
            ->orderBy('name')->selectRaw("CASE kind WHEN 'bestemming' THEN 'land ' ELSE 'reistype ' END || name AS place");
        $faqs = DB::table('faqs')->where('answer_html', 'like', $inText)->orderBy('question')->selectRaw("'veelgestelde vraag \"' || question || '\"' AS place");
        $terms = DB::table('post_terms')->where('image_media_id', $mediaId)->orderBy('name')->selectRaw("'blogcategorie ' || name AS place");
        $lists = DB::table('list_headers')->where('image_media_id', $mediaId)->orderBy('key')->select('key as place');

        return [
            ...self::texts($trips),
            ...self::texts($guides),
            ...self::texts($categories),
            ...self::texts($this->content('pages', $mediaId)->selectRaw("'pagina \"' || title || '\"' AS place")),
            ...self::texts($this->content('posts', $mediaId)->selectRaw("'blogbericht \"' || title || '\"' AS place")),
            ...self::texts($terms),
            ...self::texts($faqs),
            ...array_map(fn (string $key): string => 'kop van de lijst '.(self::LISTS[$key] ?? $key), self::texts($lists)),
        ];
    }

    /** Pages or posts with the photo in the header, in a block, in the text or in the concept. */
    private function content(string $table, string $mediaId): Builder
    {
        $inText = '%'.$mediaId.'%';

        return DB::table($table)->where(fn (Builder $any) => $any->where('image_media_id', $mediaId)
            ->orWhereRaw('blocks::text LIKE ?', [$inText])->orWhereRaw('draft::text LIKE ?', [$inText])
            // The imported text stays stored for ever and only counts while the site shows it, as in PageState and PostState.
            ->orWhere(fn (Builder $imported) => $imported->where('managed_in_crm', false)->whereRaw("blocks = '[]'::jsonb")
                ->where('body_html', 'like', $inText)))->orderBy('title');
    }

    /**
     * @return list<string>
     */
    private static function texts(Builder $query): array
    {
        return array_values(array_filter($query->pluck('place')->all(), is_string(...)));
    }
}
