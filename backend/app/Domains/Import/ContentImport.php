<?php

namespace App\Domains\Import;

use App\Domains\Blog\Post;
use App\Domains\Cms\PostTerm;
use App\Domains\Pages\Blocks\BlockCatalog;
use App\Domains\Pages\Blocks\BlockValidator;
use App\Domains\Pages\Page;
use App\Domains\Pages\PagePath;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Plain pages and blog posts from the old site. The text goes to body_html (the page shows it as one text block until
 * it is published in the CRM); a gallery under the text becomes a gallery block. Posts get their categories and tags
 * and the featured post. Pages and posts that were published in the CRM, or have a concept open, are not touched.
 */
final class ContentImport
{
    /** Paths the new site builds itself; the old site had pages there that are not imported. */
    private const GENERATED = ['/', '/reis/', '/blog/', '/faq/', '/reisleider/', '/aanmelden/', '/styleguide/'];

    private const MAX_GALLERY = 40;

    public function __construct(private readonly ImportContext $context, private readonly BlockValidator $blocks) {}

    /**
     * @param  list<array{legacy_id: int|null, path: string, title: string, pretitle: string, intro: string, body_html: string, image: string|null, gallery: array{title: string, subtitle: string, images: list<array{url: string, alt: string}>}}>  $pages
     */
    public function pages(array $pages): void
    {
        foreach ($pages as $page) {
            $path = $page['path'];
            if ($page['title'] === '' || in_array($path, self::GENERATED, true) || preg_match('~^(/[a-z0-9]+(-[a-z0-9]+)*)+/$~', $path) !== 1) {
                $this->context->report->count('pagina', 'overgeslagen');
                if ($page['title'] !== '' && ! in_array($path, self::GENERATED, true)) {
                    $this->context->report->warn("Pagina {$path} overgeslagen: het adres past niet in de nieuwe site.");
                }

                continue;
            }
            $existing = $page['legacy_id'] === null ? null : Page::query()->where('legacy_page', $page['legacy_id'])->first();
            $existing ??= Page::query()->where('path', $path)->first();
            $outcome = $this->outcome($existing, $existing?->legacy_page !== null, $existing?->managed_in_crm === true || $existing?->draft !== null);
            $this->context->report->count('pagina', $outcome);
            if ($outcome === 'bestaat al') {
                continue;
            }
            $body = $this->context->html->clean($page['body_html']);
            $imageId = $this->context->photos->id($page['image']);
            $blocks = $this->blocksFor($body, $page['gallery']);
            if ($this->context->dryRun) {
                continue;
            }
            DB::transaction(function () use ($existing, $page, $path, $body, $imageId, $blocks): void {
                $row = $existing ?? new Page(['path' => $path, 'title' => $page['title']]);
                $row->forceFill([
                    'legacy_page' => $page['legacy_id'],
                    'title' => mb_substr($page['title'], 0, 200),
                    'pretitle' => mb_substr($page['pretitle'], 0, 200),
                    'intro' => mb_substr($page['intro'], 0, 2000),
                    'image_media_id' => $imageId ?? $existing?->image_media_id,
                    'body_html' => $body,
                    'blocks' => $blocks,
                    'published' => $existing === null ? true : $existing->published,
                ])->save();
            });
        }
    }

    /**
     * @param  list<array{legacy_id: int|null, slug: string, title: string, intro: string, body_html: string, image: string|null, published_at: string|null, categories: list<string>, gallery: array{title: string, subtitle: string, images: list<array{url: string, alt: string}>}}>  $posts
     * @param  array<string, list<string>>  $termPosts  post slugs per "kind:term slug"
     */
    public function posts(array $posts, array $termPosts, string $featuredSlug): void
    {
        $termIdsByName = [];
        foreach (PostTerm::query()->where('kind', 'categorie')->get(['id', 'name']) as $term) {
            $termIdsByName[mb_strtolower($term->name)] = $term->id;
        }
        foreach ($posts as $post) {
            $slug = ImportText::slug($post['slug']);
            if ($slug === '' || $post['title'] === '' || PagePath::isReserved($slug)) {
                $this->context->report->count('blogbericht', 'overgeslagen');
                $this->context->report->warn("Blogbericht {$post['slug']} overgeslagen (geen titel of een adres dat de site zelf gebruikt).");

                continue;
            }
            $existing = $this->context->find(Post::query(), 'legacy_post', $post['legacy_id'], 'slug', $slug);
            $outcome = $this->outcome($existing, $existing?->legacy_post !== null, $existing?->managed_in_crm === true || $existing?->draft !== null);
            $this->context->report->count('blogbericht', $outcome);
            if ($outcome === 'bestaat al') {
                continue;
            }
            $body = $this->context->html->clean($post['body_html']);
            $imageId = $this->context->photos->id($post['image']);
            $blocks = $this->blocksFor($body, $post['gallery']);
            $termIds = $this->termIds($post, $slug, $termPosts, $termIdsByName);
            if ($this->context->dryRun) {
                continue;
            }
            $newSlug = $existing === null ? $this->context->freeSlug(Post::query(), 'slug', $slug, '/'.$post['slug'].'/') : $existing->slug;
            DB::transaction(function () use ($existing, $post, $newSlug, $body, $imageId, $blocks, $termIds, $featuredSlug): void {
                $row = $existing ?? new Post(['slug' => $newSlug, 'title' => $post['title']]);
                $row->forceFill([
                    'legacy_post' => $post['legacy_id'],
                    'title' => mb_substr($post['title'], 0, 200),
                    'intro' => mb_substr($post['intro'], 0, 2000),
                    'excerpt' => ImportText::summary($post['intro'] !== '' ? $post['intro'] : $post['body_html']),
                    'image_media_id' => $imageId ?? $existing?->image_media_id,
                    'body_html' => $body,
                    'blocks' => $blocks,
                    'published_at' => $this->date($post['published_at']) ?? $existing?->published_at,
                    'published' => $existing === null ? true : $existing->published,
                ])->save();
                if ($featuredSlug !== '' && $featuredSlug === $post['slug']) {
                    Post::query()->where('featured', true)->whereKeyNot($row->id)->update(['featured' => false]);
                    $row->forceFill(['featured' => true])->save();
                }
                DB::table('post_term_links')->where('post_id', $row->id)->delete();
                DB::table('post_term_links')->insert(array_map(fn (string $id): array => ['post_id' => $row->id, 'post_term_id' => $id], $termIds));
                $this->context->moved('/'.$post['slug'].'/', '/'.$row->slug.'/');
            });
        }
    }

    /** "nieuw", "bijwerken" or "bestaat al" (also when the row is managed in the CRM or has a concept open). */
    private function outcome(?object $existing, bool $linked, bool $inCrm): string
    {
        return $inCrm ? 'bestaat al' : $this->context->outcome($existing instanceof Model ? $existing : null, $linked);
    }

    /**
     * The blocks of a page or post: empty (the text is shown from body_html) unless there is a gallery under the text.
     *
     * @param  array{title: string, subtitle: string, images: list<array{url: string, alt: string}>}  $gallery
     * @return list<array<mixed>>
     */
    private function blocksFor(string $body, array $gallery): array
    {
        $ids = [];
        foreach (array_slice($gallery['images'], 0, self::MAX_GALLERY) as $image) {
            $id = $this->context->photos->id($image['url'], $image['alt']);
            if ($id !== null && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        if ($ids === []) {
            return [];
        }
        $blocks = [];
        if ($body !== '') {
            $blocks[] = ['id' => BlockValidator::newId(), 'type' => 'tekst', 'data' => ['html' => $body], 'style' => BlockCatalog::defaultStyle('tekst')];
        }
        $blocks[] = ['id' => BlockValidator::newId(), 'type' => 'galerij', 'style' => BlockCatalog::defaultStyle('galerij'),
            'data' => ['titel' => $gallery['title'], 'subtitel' => $gallery['subtitle'], 'fotos' => $ids, 'weergave' => 'strook']];

        try {
            return $this->blocks->validate($blocks, false);
        } catch (Throwable $failure) {
            $this->context->report->warn("Blokken van een pagina of bericht niet geldig: {$failure->getMessage()}");

            return [];
        }
    }

    /**
     * The ids of the categories and tags of a post: from its category links, and from the term pages that list it.
     *
     * @param  array{categories: list<string>, slug: string}  $post
     * @param  array<string, list<string>>  $termPosts
     * @param  array<string, string>  $termIdsByName
     * @return list<string>
     */
    private function termIds(array $post, string $slug, array $termPosts, array $termIdsByName): array
    {
        $ids = [];
        foreach ($post['categories'] as $name) {
            if (isset($termIdsByName[mb_strtolower($name)])) {
                $ids[] = $termIdsByName[mb_strtolower($name)];
            }
        }
        foreach ($termPosts as $key => $slugs) {
            if (! in_array($post['slug'], $slugs, true)) {
                continue;
            }
            [$kind, $termSlug] = explode(':', $key, 2);
            $id = PostTerm::query()->where('kind', $kind)->where('slug', $termSlug)->value('id');
            if (is_string($id)) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    private function date(?string $iso): ?CarbonImmutable
    {
        if ($iso === null || trim($iso) === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($iso)->utc();
        } catch (Throwable) {
            return null;
        }
    }
}
