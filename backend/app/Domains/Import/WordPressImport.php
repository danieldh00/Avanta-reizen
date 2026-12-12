<?php

namespace App\Domains\Import;

use App\Domains\Cms\PostTermKind;
use Throwable;

/**
 * One run of the WordPress import: reads the sitemaps and the pages of the old site, then imports in dependency order
 * (trip types and countries, guides, trips, FAQ, list headers, blog categories and tags). Pages and blog posts follow
 * in a later step of the conversion.
 */
final class WordPressImport
{
    /** List pages whose header goes to list_headers: key => path on the site. */
    private const LIST_PAGES = ['reis' => '/reis/', 'reisleider' => '/reisleider/', 'blog' => '/blog/', 'faq' => '/faq/', 'aanmelden' => '/aanmelden/'];

    public function __construct(private readonly ImportContext $context) {}

    public function run(): void
    {
        $groups = $this->context->site->sitemaps();
        foreach (['journey-category' => 'reistype of land', 'guide' => 'reisleider', 'journey' => 'reis', 'faq-category' => 'faq-categorie', 'faq' => 'faq-vraag', 'category' => 'blogcategorie', 'post_tag' => 'blogtag'] as $group => $kind) {
            $this->context->report->count($kind, 'op de site', count($groups[$group] ?? []));
        }

        $categories = array_column($this->context->readAll($groups['journey-category'] ?? [], WordPressPages::category(...)), 'item');
        $guides = array_values(array_filter(
            array_column($this->context->readAll($groups['guide'] ?? [], WordPressPages::guide(...)), 'item'),
            fn (array $guide): bool => $guide['slug'] !== 'reisleider' && $guide['name'] !== ''));
        $trips = array_values(array_filter(
            array_column($this->context->readAll($groups['journey'] ?? [], WordPressPages::trip(...)), 'item'),
            fn (array $trip): bool => $trip['slug'] !== 'reis' && $trip['title'] !== ''));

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
        (new TripImport($this->context))->run($trips, $guideIds, $categoryIds, $teasers);

        $cms = new CmsImport($this->context);
        $cms->faqs(array_column($this->context->readAll($groups['faq-category'] ?? [], WordPressPages::faqCategory(...)), 'item'));
        $this->context->report->count('lijstkop', 'op de site', count(self::LIST_PAGES));
        $cms->listHeaders($this->listHeaders());
        $cms->terms(PostTermKind::Category, array_column($this->context->readAll($groups['category'] ?? [], WordPressPages::term(...)), 'item'));
        $cms->terms(PostTermKind::Tag, array_column($this->context->readAll($groups['post_tag'] ?? [], WordPressPages::term(...)), 'item'));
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
                $this->context->report->warn("{$path}: {$failure->getMessage()}");
            }
        }

        return $headers;
    }
}
