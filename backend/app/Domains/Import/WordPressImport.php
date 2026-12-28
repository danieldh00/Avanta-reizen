<?php

namespace App\Domains\Import;

use App\Domains\Cms\PostTermKind;
use App\Domains\Pages\Blocks\BlockValidator;
use Throwable;

/**
 * One run of the WordPress import: reads the sitemaps and the pages of the old site, then imports in dependency order
 * (trip types and countries, guides, trips, FAQ, list headers, blog categories and tags, pages, blog posts).
 */
final class WordPressImport
{
    /** List pages whose header goes to list_headers: key => path on the site. */
    private const LIST_PAGES = ['reis' => '/reis/', 'reisleider' => '/reisleider/', 'blog' => '/blog/', 'faq' => '/faq/', 'aanmelden' => '/aanmelden/'];

    public function __construct(private readonly ImportContext $context) {}

    public function run(): void
    {
        $groups = $this->context->site->sitemaps();
        foreach (['journey-category' => 'reistype of land', 'guide' => 'reisleider', 'journey' => 'reis', 'faq-category' => 'faq-categorie', 'faq' => 'faq-vraag', 'category' => 'blogcategorie', 'post_tag' => 'blogtag', 'page' => 'pagina', 'post' => 'blogbericht'] as $group => $kind) {
            $this->context->report->count($kind, 'op de site', count($groups[$group] ?? []));
        }

        $categories = array_column($this->context->readAll('reistype of land', $groups['journey-category'] ?? [], WordPressPages::category(...)), 'item');
        $guides = array_values(array_filter(
            array_column($this->context->readAll('reisleider', $groups['guide'] ?? [], WordPressPages::guide(...)), 'item'),
            fn (array $guide): bool => $guide['slug'] !== 'reisleider' && $this->hasTitle('reisleider', $guide['slug'], $guide['name'])));
        $trips = array_values(array_filter(
            array_column($this->context->readAll('reis', $groups['journey'] ?? [], WordPressPages::trip(...)), 'item'),
            fn (array $trip): bool => $trip['slug'] !== 'reis' && $this->hasTitle('reis', $trip['slug'], $trip['title'])));

        $typeSlugs = [];
        $destinationSlugs = [];
        foreach ($trips as $trip) {
            $typeSlugs += array_fill_keys($trip['types'], true);
            $destinationSlugs += array_fill_keys($trip['destinations'], true);
        }
        $teasers = [];
        foreach ($categories as $category) {
            foreach ($category['teasers'] as $teaser) {
                $teasers[$teaser['slug']] ??= $teaser;
            }
        }

        $categoryIds = (new CategoryImport($this->context))->run($categories, $typeSlugs, $destinationSlugs);
        $guideIds = (new GuideImport($this->context))->run($guides, $this->guideOrder());
        (new TripImport($this->context))->run($trips, $guideIds, $categoryIds, $teasers, count($categories) === count($groups['journey-category'] ?? []));

        $cms = new CmsImport($this->context);
        $cms->faqs(array_column($this->context->readAll('faq-categorie', $groups['faq-category'] ?? [], WordPressPages::faqCategory(...)), 'item'));
        $this->context->report->count('lijstkop', 'op de site', count(self::LIST_PAGES));
        $cms->listHeaders($this->listHeaders());
        $terms = $cms->terms(PostTermKind::Category, array_column($this->context->readAll('blogcategorie', $groups['category'] ?? [], WordPressPages::term(...)), 'item'));
        $terms += $cms->terms(PostTermKind::Tag, array_column($this->context->readAll('blogtag', $groups['post_tag'] ?? [], WordPressPages::term(...)), 'item'));

        $validator = app(BlockValidator::class);
        $content = new ContentImport($this->context, $validator);
        $content->pages(array_column($this->context->readAll('pagina', $groups['page'] ?? [], WordPressPages::page(...)), 'item'));

        $this->homepage($validator);

        $termUrls = array_merge($groups['category'] ?? [], $groups['post_tag'] ?? []);
        $termPosts = $this->termPosts($termUrls, $groups);
        $content->posts(
            array_column($this->context->readAll('blogbericht', $groups['post'] ?? [], WordPressPages::post(...)), 'item'),
            $termPosts,
            $this->featuredPost(),
            $terms,
            count($termPosts) === count($termUrls),
        );
    }

    /** A page without a title is an error page the old site sent with status 200: counted as not read. */
    private function hasTitle(string $kind, string $slug, string $title): bool
    {
        if ($title === '') {
            $this->context->failed($kind, $slug, 'pagina zonder titel');
        }

        return $title !== '';
    }

    /**
     * The posts listed on each category and tag page: slugs per "kind:slug".
     *
     * @param  list<string>  $urls
     * @param  array<string, list<string>>  $groups
     * @return array<string, list<string>>
     */
    private function termPosts(array $urls, array $groups): array
    {
        $result = [];
        foreach ($urls as $url) {
            $kind = in_array($url, $groups['post_tag'] ?? [], true) ? 'tag' : 'categorie';
            try {
                $result[$kind.':'.ImportText::slug(ImportText::lastSegment($url))] = WordPressPages::termPosts($this->context->site->page($url));
            } catch (Throwable $failure) {
                $this->context->report->warn("{$url}: {$failure->getMessage()}");
            }
        }

        return $result;
    }

    private function homepage(BlockValidator $validator): void
    {
        $this->context->report->count('homepage', 'op de site', 1);
        try {
            $home = WordPressPages::home($this->context->site->page($this->context->site->url('/')));
        } catch (Throwable $failure) {
            $this->context->report->count('homepage', 'mislukt');
            $this->context->report->warn("Homepage niet gelezen: {$failure->getMessage()}");

            return;
        }
        (new HomeImport($this->context, $validator))->run($home);
    }

    private function featuredPost(): string
    {
        try {
            return WordPressPages::featuredPost($this->context->site->page($this->context->site->url('/blog/')));
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * @return list<string>
     */
    private function guideOrder(): array
    {
        try {
            return WordPressPages::guideOrder($this->context->site->page($this->context->site->url('/reisleider/')));
        } catch (Throwable $failure) {
            $this->context->report->warn("/reisleider/: {$failure->getMessage()}");

            return [];
        }
    }

    /**
     * @return array<string, array{pretitle: string, title: string, image: string|null, introduction: string}>
     */
    private function listHeaders(): array
    {
        $headers = [];
        foreach (self::LIST_PAGES as $key => $path) {
            try {
                $headers[$key] = WordPressPages::archiveHeader($this->context->site->page($this->context->site->url($path)));
            } catch (Throwable $failure) {
                $this->context->failed('lijstkop', $path, $failure->getMessage());
            }
        }

        return $headers;
    }
}
