<?php

namespace App\Domains\Import;

use App\Domains\Blog\Post;
use App\Domains\Cms\PostTerm;
use App\Domains\Pages\Blocks\BlockCatalog;
use App\Domains\Pages\Blocks\BlockValidator;
use App\Domains\Pages\Page;
use App\Domains\Pages\PagePath;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Plain pages and blog posts from the old site. The text goes to body_html (the page shows it as one text block until
 * it is published in the CRM); a gallery under the text or a YouTube video in it makes it a page of blocks. Posts get their categories and tags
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
            $source = new ImportSource('pagina', (string) ($page['legacy_id'] ?? $path), "Pagina {$path}", $page);
            $outcome = $this->context->ledger->decide($source, $existing, $existing?->legacy_page !== null, managed: $existing?->managed_in_crm === true || $existing?->draft !== null);
            if (! $outcome->writes()) {
                if ($existing !== null && ! $this->context->dryRun && $outcome !== ImportOutcome::Unchanged) {
                    if ($outcome === ImportOutcome::Linked) {
                        $existing->forceFill(['legacy_page' => $page['legacy_id']])->save();
                    }
                    $this->context->ledger->kept($source, $existing->id);
                }

                continue;
            }
            $missingBefore = $this->context->photos->missing();
            $parts = $this->context->html->parts($page['body_html'], $source->name);
            $body = self::text($parts);
            $imageId = $this->context->photos->id($page['image']);
            $blocks = $this->blocksFor($parts, $page['gallery'], $source->name);
            if ($this->context->dryRun) {
                continue;
            }
            $complete = $this->context->photos->missing() === $missingBefore;
            DB::transaction(function () use ($existing, $page, $path, $body, $imageId, $blocks, $source, $complete): void {
                if (! $this->context->ledger->confirm($source, $existing)) {
                    return;
                }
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
                $this->context->ledger->written($source, $row->id, $complete);
            });
        }
    }

    /**
     * @param  list<array{legacy_id: int|null, slug: string, title: string, intro: string, body_html: string, image: string|null, published_at: string|null, categories: list<string>, gallery: array{title: string, subtitle: string, images: list<array{url: string, alt: string}>}}>  $posts
     * @param  array<string, list<string>>  $termPosts  post slugs per "kind:term slug"
     * @param  array<string, string>  $knownTerms  term id per "kind:old slug" and per "naam:old name" (CmsImport::terms)
     * @param  bool  $termsRead  false when a term page could not be read: an existing post then keeps the terms it has
     */
    public function posts(array $posts, array $termPosts, string $featuredSlug, array $knownTerms = [], bool $termsRead = true): void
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
            $termIds = $this->termIds($post, $termPosts, $termIdsByName, $knownTerms);
            if (! $termsRead && $existing !== null) {
                $current = PostTerm::query()->whereIn('id', DB::table('post_term_links')->where('post_id', $existing->id)->select('post_term_id'))
                    ->get(['id'])->map(fn (PostTerm $term): string => $term->id)->all();
                $termIds = array_values(array_unique([...$termIds, ...$current]));
            }
            $source = new ImportSource('blogbericht', (string) ($post['legacy_id'] ?? $slug), "Blogbericht {$post['slug']}",
                // What the old site could not tell this time is not compared.
                [...$post, ...($termsRead ? ['term_ids' => $termIds] : []), ...($featuredSlug === '' ? [] : ['featured' => $featuredSlug === $post['slug']])]);
            $outcome = $this->context->ledger->decide($source, $existing, $existing?->legacy_post !== null, managed: $existing?->managed_in_crm === true || $existing?->draft !== null);
            if (! $outcome->writes()) {
                if ($existing !== null && ! $this->context->dryRun && $outcome !== ImportOutcome::Unchanged) {
                    if ($outcome === ImportOutcome::Linked) {
                        $existing->forceFill(['legacy_post' => $post['legacy_id']])->save();
                    }
                    $this->context->ledger->kept($source, $existing->id);
                }

                continue;
            }
            $missingBefore = $this->context->photos->missing();
            $parts = $this->context->html->parts($post['body_html'], $source->name);
            $body = self::text($parts);
            $imageId = $this->context->photos->id($post['image']);
            $blocks = $this->blocksFor($parts, $post['gallery'], $source->name);
            if ($this->context->dryRun) {
                continue;
            }
            $newSlug = $existing === null ? $this->context->freeSlug(Post::query(), 'slug', $slug, '/'.$post['slug'].'/') : $existing->slug;
            $complete = $termsRead && $this->context->photos->missing() === $missingBefore;
            DB::transaction(function () use ($existing, $post, $newSlug, $body, $imageId, $blocks, $termIds, $featuredSlug, $source, $complete): void {
                $featured = $featuredSlug !== '' && $featuredSlug === $post['slug'];
                if ($featured) {
                    // The same lock, before the row lock, as PostEditor::changeDetails.
                    DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['posts:featured']);
                }
                if (! $this->context->ledger->confirm($source, $existing)) {
                    return;
                }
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
                if ($featured) {
                    $this->feature($row);
                }
                DB::table('post_term_links')->where('post_id', $row->id)->delete();
                DB::table('post_term_links')->insert(array_map(fn (string $id): array => ['post_id' => $row->id, 'post_term_id' => $id], $termIds));
                $this->context->moved('/'.$post['slug'].'/', '/'.$row->slug.'/');
                $this->context->ledger->written($source, $row->id, $complete);
            });
        }
    }

    /**
     * Features the post that the old site features, unless the office chose another one in the CRM: that choice is on
     * the audit trail of the chosen post, not of the post that lost its place.
     */
    private function feature(Post $row): void
    {
        $current = Post::query()->where('featured', true)->whereKeyNot($row->id)->first();
        if ($current !== null) {
            if (! $this->context->update && $this->context->ledger->fieldChangedInCrm('blogbericht', $current, 'post.details_changed', 'featured')) {
                $this->context->report->warn("Op de oude site is \"{$row->title}\" uitgelicht; hier blijft \"{$current->title}\" uitgelicht, want dat is in het CRM gekozen.", true);

                return;
            }
            $current->forceFill(['featured' => false])->save();
        }
        $row->forceFill(['featured' => true])->save();
    }

    /**
     * The text of the parts without the videos (body_html: search, summary, and the page when it has no blocks).
     *
     * @param  list<array{html: string}|array{video: string, title: string}>  $parts
     */
    private static function text(array $parts): string
    {
        return implode('', array_map(fn (array $part): string => $part['html'] ?? '', $parts));
    }

    /**
     * The blocks of a page or post: empty (the text is shown from body_html) unless there is a video in the text or a
     * gallery under it.
     *
     * @param  list<array{html: string}|array{video: string, title: string}>  $parts
     * @param  array{title: string, subtitle: string, images: list<array{url: string, alt: string}>}  $gallery
     * @return list<array<mixed>>
     */
    private function blocksFor(array $parts, array $gallery, string $where): array
    {
        $ids = [];
        foreach (array_slice($gallery['images'], 0, self::MAX_GALLERY) as $image) {
            $id = $this->context->photos->id($image['url'], $image['alt']);
            if ($id !== null && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        $blocks = [];
        foreach ($parts as $part) {
            [$type, $data] = isset($part['video'])
                ? ['video', ['youtube' => $part['video'], 'titel' => $part['title'], 'foto' => null]]
                : ['tekst', ['html' => $part['html']]];
            $blocks[] = ['id' => BlockValidator::newId(), 'type' => $type, 'data' => $data, 'style' => BlockCatalog::defaultStyle($type)];
        }
        if ($ids !== []) {
            $blocks[] = ['id' => BlockValidator::newId(), 'type' => 'galerij', 'style' => BlockCatalog::defaultStyle('galerij'),
                'data' => ['titel' => $gallery['title'], 'subtitel' => $gallery['subtitle'], 'fotos' => $ids, 'weergave' => 'strook']];
        } elseif (! in_array('video', array_column($blocks, 'type'), true)) {
            return [];
        }

        try {
            return $this->blocks->validate($blocks, false);
        } catch (Throwable $failure) {
            $this->context->report->warn("{$where}: blokken niet geldig ({$failure->getMessage()}).", true);

            return [];
        }
    }

    /**
     * The ids of the categories and tags of a post: from its category links, and from the term pages that list it.
     *
     * @param  array{categories: list<string>, slug: string}  $post
     * @param  array<string, list<string>>  $termPosts
     * @param  array<string, string>  $termIdsByName
     * @param  array<string, string>  $knownTerms
     * @return list<string>
     */
    private function termIds(array $post, array $termPosts, array $termIdsByName, array $knownTerms): array
    {
        $ids = [];
        foreach ($post['categories'] as $name) {
            // By the name on the old site first: the term may have another name in the CRM now.
            $id = $knownTerms['naam:'.mb_strtolower($name)] ?? $termIdsByName[mb_strtolower($name)] ?? null;
            if ($id !== null) {
                $ids[] = $id;
            }
        }
        foreach ($termPosts as $key => $slugs) {
            if (! in_array($post['slug'], $slugs, true)) {
                continue;
            }
            [$kind, $termSlug] = explode(':', $key, 2);
            $id = $knownTerms[$key] ?? PostTerm::query()->where('kind', $kind)->where('slug', $termSlug)->value('id');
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
