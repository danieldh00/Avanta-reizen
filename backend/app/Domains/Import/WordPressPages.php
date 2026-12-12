<?php

namespace App\Domains\Import;

use DOMElement;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Reads the page types of the old WordPress site into plain arrays: trip, guide, trip category, FAQ category and the
 * archive pages. Addresses of photos stay those of the old site; the import downloads them.
 */
final class WordPressPages
{
    /**
     * A trip (post type journey).
     *
     * @return array{legacy_id: int|null, slug: string, title: string, tagline: string, header_image: string|null,
     *     og_image: string|null, body_html: string, trip_code: string|null, departure_date: string|null,
     *     duration_label: string, duration_days: int|null, price_cents: int|null, old_price_cents: int|null,
     *     offer_until: string|null, extra_costs_cents: int|null, destinations: list<string>, types: list<string>,
     *     guide_slug: string|null, guaranteed: bool, fully_booked: bool, status_label: string,
     *     gallery: array{title: string, subtitle: string, images: list<array{url: string, alt: string}>}}
     */
    public static function trip(string $html, string $url): array
    {
        $page = new WordPressPage($html);
        $facts = self::tripFacts($page);
        $guideLinks = [...$page->links('.guide-widget__title a'), ...(isset($facts['reisleider']) ? $page->links('a', $facts['reisleider']) : [])];
        $guideSlug = null;
        foreach ($guideLinks as $link) {
            if (preg_match('~/reisleider/([^/]+)/?~', $link, $match) === 1) {
                $guideSlug = rawurldecode($match[1]);
                break;
            }
        }
        $durationLabel = isset($facts['reisduur']) ? ImportText::line($facts['reisduur']->text('', false)) : '';
        $bodyHtml = $page->content();
        $bodyText = ImportText::line(strip_tags($bodyHtml));
        $places = preg_match('/\[\s*(NOG \d+ PLAATS(?:EN)?|VOLGEBOEKT|LAATSTE PLAATS(?:EN)?)\s*\]/i', $bodyText, $placesMatch) === 1;

        return [
            'legacy_id' => $page->legacyId(),
            'slug' => ImportText::lastSegment($url),
            'title' => $page->title(),
            'tagline' => $page->introduction(),
            'header_image' => $page->headerImage(),
            'og_image' => $page->meta('og:image'),
            'body_html' => $bodyHtml,
            'trip_code' => isset($facts['reiscode']) ? (ImportText::line($facts['reiscode']->text('', false)) ?: null) : null,
            'departure_date' => isset($facts['vertrek']) ? ImportText::date($facts['vertrek']->text('', false)) : null,
            'duration_label' => $durationLabel,
            'duration_days' => preg_match('/(\d+)/', $durationLabel, $days) === 1 ? (int) $days[1] : null,
            ...self::tripPrices($page),
            'destinations' => isset($facts['bestemming']) ? array_map(ImportText::lastSegment(...), $page->links('a', $facts['bestemming'])) : [],
            'types' => array_map(ImportText::lastSegment(...), $page->links('.trip-types a.trip-type')),
            'guide_slug' => $guideSlug,
            'guaranteed' => preg_match('/gegarandeerd/i', $page->text('.trip__guaranteed')) === 1,
            'fully_booked' => preg_match('/volgeboekt/i', $page->text('.trip__meta .btn--inactive')) === 1,
            'status_label' => $places ? mb_strtolower($placesMatch[1]) : '',
            'gallery' => $page->gallery(),
        ];
    }

    /**
     * The fact list of a trip (dt/dd in .trip__meta): the dd per label in lower case.
     *
     * @return array<string, Crawler>
     */
    private static function tripFacts(WordPressPage $page): array
    {
        $facts = [];
        $label = '';
        foreach ($page->root->filter('.trip__meta dl > *') as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            if (strtolower($node->tagName) === 'dt') {
                $label = mb_strtolower(ImportText::line($node->textContent));
            } elseif (strtolower($node->tagName) === 'dd' && $label !== '') {
                $facts[$label] = new Crawler($node);
            }
        }

        return $facts;
    }

    /**
     * The prices of a trip: the price, the old price of an offer, the end of the offer and the extra costs.
     *
     * @return array{price_cents: int|null, old_price_cents: int|null, offer_until: string|null, extra_costs_cents: int|null}
     */
    private static function tripPrices(WordPressPage $page): array
    {
        $price = $page->root->filter('.trip__meta .trip__price');
        $priceText = $price->count() === 0 ? '' : $price->first()->text('', false);
        $oldPrice = $page->text('.trip__meta .trip__price--old');
        if ($oldPrice !== '') {
            $priceText = str_replace($oldPrice, '', ImportText::line($priceText));
        }
        $extra = $page->text('.trip__meta .trip__additional-costs span');

        return [
            'price_cents' => ImportText::cents($priceText),
            'old_price_cents' => $oldPrice === '' ? null : ImportText::cents($oldPrice),
            'offer_until' => ImportText::date($page->text('.trip__meta .trip__offer-date')),
            'extra_costs_cents' => $extra === '' ? null : ImportText::cents($extra),
        ];
    }

    /**
     * A guide with the profile details next to the text.
     *
     * @return array{legacy_id: int|null, slug: string, name: string, surname: string, city: string, since: string,
     *     quote: string, intro: string, body_html: string, portrait: string|null, image: string|null,
     *     gallery: array{title: string, subtitle: string, images: list<array{url: string, alt: string}>}}
     */
    public static function guide(string $html, string $url): array
    {
        $page = new WordPressPage($html);
        $since = $page->text('.guide__year');

        return [
            'legacy_id' => $page->legacyId(),
            'slug' => ImportText::lastSegment($url),
            'name' => $page->title(),
            'surname' => $page->text('.guide__surname'),
            'city' => $page->text('.guide__city'),
            'since' => preg_match('/^(19|20)\d{2}$/', $since) === 1 ? $since : '',
            'quote' => trim((string) preg_replace('/^[`\'"‘“]+|[`\'"’”]+$/u', '', $page->text('.guide__quote'))),
            'intro' => $page->introduction(),
            'body_html' => $page->html('.page-content__text') ?: $page->content(),
            'portrait' => $page->attr('.guide__featured-image img', 'src') ?? $page->meta('og:image'),
            'image' => $page->attr('.guide__image img', 'src'),
            'gallery' => $page->gallery(),
        ];
    }

    /**
     * A trip category (destination or trip type) with the trips in its list (for "new" and the card photo).
     *
     * @return array{legacy_id: int|null, slug: string, name: string, intro: string, body_html: string,
     *     header_image: string|null, teasers: list<array{slug: string, is_new: bool, image: string|null}>}
     */
    public static function category(string $html, string $url): array
    {
        $page = new WordPressPage($html);
        $teasers = [];
        foreach ($page->root->filter('.archive--journey .list__item') as $item) {
            $crawler = new Crawler($item);
            $link = $crawler->filter('a.post-teaser');
            $href = $link->count() === 0 ? '' : (string) $link->first()->attr('href');
            if ($href !== '') {
                $teasers[] = [
                    'slug' => ImportText::lastSegment($href),
                    'is_new' => $link->first()->attr('data-new') === '1',
                    'image' => $page->attr('img', 'src', $crawler),
                ];
            }
        }
        $intro = $page->introduction();

        return [
            'legacy_id' => $page->legacyId(),
            'slug' => ImportText::lastSegment($url),
            'name' => $page->title(),
            'intro' => $intro !== '' ? $intro : $page->pretitle(),
            'body_html' => $page->html('.page-content__text'),
            'header_image' => $page->headerImage(),
            'teasers' => $teasers,
        ];
    }

    /**
     * A FAQ category with its questions and answers in order.
     *
     * @return array{slug: string, name: string, items: list<array{question: string, answer_html: string}>}
     */
    public static function faqCategory(string $html, string $url): array
    {
        $page = new WordPressPage($html);
        $items = [];
        foreach ($page->root->filter('article.faq') as $article) {
            $crawler = new Crawler($article);
            $question = $page->text('.faq__question', $crawler);
            $answer = $crawler->filter('.faq__answer');
            if ($question !== '') {
                $items[] = ['question' => $question, 'answer_html' => $answer->count() === 0 ? '' : trim($answer->first()->html(''))];
            }
        }

        return ['slug' => ImportText::lastSegment($url), 'name' => $page->title(), 'items' => $items];
    }

    /**
     * The header of an archive page (trips, guides, blog, FAQ, sign-up).
     *
     * @return array{pretitle: string, title: string, image: string|null, introduction: string}
     */
    public static function archiveHeader(string $html): array
    {
        $page = new WordPressPage($html);

        return ['pretitle' => $page->pretitle(), 'title' => $page->title(), 'image' => $page->headerImage(), 'introduction' => $page->introduction()];
    }

    /**
     * A blog category or tag page (/category/<slug>/, /tag/<slug>/): old term id, name, introduction and header photo.
     *
     * @return array{legacy_id: int|null, slug: string, name: string, intro: string, image: string|null}
     */
    public static function term(string $html, string $url): array
    {
        $page = new WordPressPage($html);

        return [
            'legacy_id' => $page->legacyId(),
            'slug' => ImportText::lastSegment($url),
            'name' => $page->title(),
            'intro' => $page->introduction(),
            'image' => $page->headerImage(),
        ];
    }

    /**
     * A blog post: text, header photo, post date and the names of its categories.
     *
     * @return array{legacy_id: int|null, slug: string, title: string, intro: string, body_html: string, image: string|null,
     *     published_at: string|null, categories: list<string>, gallery: array{title: string, subtitle: string, images: list<array{url: string, alt: string}>}}
     */
    public static function post(string $html, string $url): array
    {
        $page = new WordPressPage($html);
        $categories = [];
        foreach ($page->root->filter('a[rel~="category"]') as $link) {
            $name = ImportText::line($link->textContent);
            if ($name !== '') {
                $categories[$name] = $name;
            }
        }

        return [
            'legacy_id' => $page->legacyId(),
            'slug' => ImportText::lastSegment($url),
            'title' => $page->title(),
            'intro' => $page->introduction(),
            'body_html' => $page->content(),
            'image' => $page->headerImage() ?? $page->meta('og:image'),
            'published_at' => $page->meta('article:published_time'),
            'categories' => array_values($categories),
            'gallery' => $page->gallery(),
        ];
    }

    /**
     * A plain page on its full path.
     *
     * @return array{legacy_id: int|null, path: string, title: string, pretitle: string, intro: string, body_html: string,
     *     image: string|null, gallery: array{title: string, subtitle: string, images: list<array{url: string, alt: string}>}}
     */
    public static function page(string $html, string $url): array
    {
        $page = new WordPressPage($html);

        return [
            'legacy_id' => $page->legacyId(),
            'path' => ImportText::path($url),
            'title' => $page->title(),
            'pretitle' => $page->pretitle(),
            'intro' => $page->introduction(),
            'body_html' => $page->content(),
            'image' => $page->headerImage(),
            'gallery' => $page->gallery(),
        ];
    }

    /**
     * The slugs of the posts listed on a category or tag page, in order.
     *
     * @return list<string>
     */
    public static function termPosts(string $html): array
    {
        $page = new WordPressPage($html);

        return array_values(array_filter(array_map(ImportText::lastSegment(...), $page->links('.archive--post a.post-teaser'))));
    }

    /** The slug of the featured post on /blog/ (the big one on the right), or ''. */
    public static function featuredPost(string $html): string
    {
        $page = new WordPressPage($html);
        $links = $page->links('.featured-post a.post-teaser');

        return $links === [] ? '' : ImportText::lastSegment($links[0]);
    }

    /**
     * The order of the guides on /reisleider/ (slugs; a guide whose address is an old id keeps the number).
     *
     * @return list<string>
     */
    public static function guideOrder(string $html): array
    {
        $page = new WordPressPage($html);

        return array_values(array_filter(array_map(ImportText::lastSegment(...), $page->links('.archive--guide a.post-teaser'))));
    }

    /**
     * The tags above the blog on /blog/ (the external archive link is left out).
     *
     * @return list<array{slug: string, name: string}>
     */
    public static function blogTags(string $html): array
    {
        $page = new WordPressPage($html);
        $tags = [];
        foreach ($page->root->filter('.tags a.tags__item') as $link) {
            if (! $link instanceof DOMElement || str_contains($link->getAttribute('class'), 'tags__item--extern')) {
                continue;
            }
            $href = $link->getAttribute('href');
            $name = ImportText::line($link->textContent);
            if ($name !== '' && preg_match('~/tag/[^/]+/?$~', $href) === 1) {
                $tags[] = ['slug' => ImportText::lastSegment($href), 'name' => $name];
            }
        }

        return $tags;
    }

    /**
     * The fixed parts of the homepage: slider, section titles, inspiration slides and the "over Avanta" block. Links and
     * photos keep the addresses of the old site; the import turns them into paths and library photos.
     *
     * @return array{slides: list<array{pretitle: string, title: string, button: string, href: string, image: string|null, video: string}>,
     *     sections: array{lastMinutes: array{title: string, subtitle: string, button: string}, types: array{title: string, subtitle: string, button: string}, destinations: array{title: string, subtitle: string, button: string}, blog: array{title: string, subtitle: string, button: string}},
     *     inspiration: list<array{title: string, text: string, image: string|null}>,
     *     about: array{title: string, text: string, linkLabel: string, href: string, image: string|null}}
     */
    public static function home(string $html): array
    {
        $page = new WordPressPage($html);
        $section = function (string $selector) use ($page): array {
            $node = $page->root->filter($selector);
            if ($node->count() === 0) {
                return ['title' => '', 'subtitle' => '', 'button' => ''];
            }
            $within = $node->first();

            return [
                'title' => $page->text('.section__title', $within),
                'subtitle' => $page->text('.section__subtitle', $within),
                'button' => $page->text('.section__footer .btn', $within),
            ];
        };
        $slides = [];
        foreach ($page->root->filter('.homepage__slides .slide') as $element) {
            $slide = new Crawler($element);
            $frame = $page->attr('.slide__video iframe', 'src', $slide) ?? '';
            $slides[] = [
                'pretitle' => $page->text('.slide__pretitle', $slide),
                'title' => $page->text('.slide__title', $slide),
                'button' => $page->text('.slide__btn', $slide),
                'href' => $page->attr('.slide__btn', 'href', $slide) ?? '',
                'image' => ImportText::backgroundUrl($page->attr('.slide__image', 'style', $slide)),
                'video' => preg_match('~/embed/([A-Za-z0-9_-]{11})~', $frame, $match) === 1 ? $match[1] : '',
            ];
        }
        $inspiration = [];
        foreach ($page->root->filter('.homepage__inspiration .slide') as $element) {
            $slide = new Crawler($element);
            $inspiration[] = [
                'title' => $page->text('.slide__title', $slide),
                'text' => $page->text('.slide__text', $slide),
                'image' => ImportText::backgroundUrl($page->attr('.slide__figure', 'style', $slide)),
            ];
        }
        $about = $page->root->filter('.homepage__about');
        $within = $about->count() === 0 ? null : $about->first();
        $link = $within?->filter('.readon');
        $content = $within?->filter('.section__content');
        $text = '';
        if ($content !== null && $content->count() > 0) {
            $node = $content->first();
            foreach ($node->filter('.readon') as $readon) {
                $readon->parentNode?->removeChild($readon);
            }
            $text = ImportText::line($node->text('', false));
        }

        return [
            'slides' => $slides,
            'sections' => [
                'lastMinutes' => $section('.homepage__last-minutes'),
                'types' => $section('.homepage__trip-types'),
                'destinations' => $section('.homepage__popular'),
                'blog' => $section('.homepage__blog'),
            ],
            'inspiration' => $inspiration,
            'about' => [
                'title' => $within === null ? '' : $page->text('.section__title', $within),
                'text' => $text,
                'linkLabel' => $link !== null && $link->count() > 0 ? ImportText::line($link->first()->text('', false)) : '',
                'href' => $link !== null && $link->count() > 0 ? trim((string) $link->first()->attr('href')) : '',
                'image' => $within === null ? null : $page->attr('.about__image img', 'src', $within),
            ],
        ];
    }
}
