<?php

namespace App\Domains\PublicSite;

use App\Domains\Pages\PagePath;
use App\Domains\Redirects\NotFoundLog;
use App\Domains\Redirects\Redirect;
use App\Support\PublicForms\VisitorAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/public (open, limit "public"): pages, blog, FAQ, menus, list headers, settings, sitemap, search and redirects
 * for the public site. Answers are cached briefly; only published content, never personal data.
 */
class PublicContentController
{
    /** Most slugs one selection answers. */
    private const SELECTION_MAX = 50;

    private const PAGE_PATH = '#^/([a-z0-9]+(-[a-z0-9]+)*/)*\z#';

    public function __construct(
        private readonly PublicPages $pages,
        private readonly PublicBlog $blog,
        private readonly PublicCms $cms,
        private readonly PublicSiteInfo $site,
        private readonly PublicSitemap $sitemap,
        private readonly PublicSearch $search,
        private readonly PublicCache $cache,
        private readonly NotFoundLog $notFoundLog,
    ) {}

    /**
     * GET /api/public/paginas?pad=/over/avanta/: one published page (`/` is the homepage). An address no page can have
     * (capitals, an underscore, an accent, too long) is simply not found: the site then looks for a redirect.
     */
    public function page(Request $request): JsonResponse
    {
        $request->validate(['pad' => ['required', 'string', 'starts_with:/']]);
        $path = $request->string('pad')->value();
        if (strlen($path) > PagePath::MAX || preg_match(self::PAGE_PATH, $path) !== 1) {
            return $this->notFound();
        }
        $page = $this->cache->rememberFound('page', ['path' => $path], fn (): ?array => $this->pages->page($path));

        return $page === null ? $this->notFound() : response()->json($page);
    }

    /**
     * GET /api/public/blog?pagina=&aantal=: visible posts, newest first.
     */
    public function posts(Request $request): JsonResponse
    {
        $request->validate([
            'pagina' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'aantal' => ['sometimes', 'integer', 'min:1', 'max:'.PublicBlog::PER_PAGE_MAX],
        ]);

        // Free numbers: not cached, so the number of cache items does not follow what a visitor types.
        return response()->json($this->blog->posts($request->integer('pagina', 1), $request->integer('aantal', 12)));
    }

    /**
     * GET /api/public/blog/bericht/{slug}: one visible post with blocks, photos and terms.
     */
    public function post(string $slug): JsonResponse
    {
        $post = $this->cache->rememberFound('post', ['slug' => $slug], fn (): ?array => $this->blog->post($slug));

        return $post === null ? $this->notFound() : response()->json($post);
    }

    /**
     * GET /api/public/blog/kenmerken: the tags and the featured post.
     */
    public function highlights(): JsonResponse
    {
        return response()->json($this->cache->remember('blog-highlights', [], fn (): array => $this->blog->highlights()));
    }

    /**
     * GET /api/public/blog/selectie?slugs=a,b: teasers of these posts, in that order.
     */
    public function selection(Request $request): JsonResponse
    {
        $request->validate(['slugs' => ['required', 'string', 'max:20000']]);
        $slugs = array_values(array_filter(explode(',', $request->string('slugs')->value()), fn (string $slug): bool => preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) === 1));

        // Free-form input and cheap to answer: never cached, at most SELECTION_MAX slugs.
        return response()->json(['items' => $this->blog->bySlugs(array_slice(array_values(array_unique($slugs)), 0, self::SELECTION_MAX))]);
    }

    /**
     * GET /api/public/blog/term/{kind}/{slug}: a category or tag with its visible posts.
     */
    public function term(string $kind, string $slug): JsonResponse
    {
        $term = $this->cache->rememberFound('post-term', ['kind' => $kind, 'slug' => $slug], fn (): ?array => $this->blog->term($kind, $slug));

        return $term === null ? $this->notFound() : response()->json($term);
    }

    /**
     * GET /api/public/faq: the questions per category.
     */
    public function faq(): JsonResponse
    {
        return response()->json($this->cache->remember('faq', [], fn (): array => $this->cms->faq()));
    }

    /**
     * GET /api/public/menus: main and footer menu.
     */
    public function menus(): JsonResponse
    {
        return response()->json($this->cache->remember('menus', [], fn (): array => $this->cms->menus()));
    }

    /**
     * GET /api/public/lijstkoppen: the headers of the list pages.
     */
    public function headers(): JsonResponse
    {
        return response()->json($this->cache->remember('list-headers', [], fn (): array => $this->cms->headers()));
    }

    /**
     * GET /api/public/site: the settings every page needs.
     */
    public function site(): JsonResponse
    {
        return response()->json($this->cache->remember('site', [], fn (): array => $this->site->settings()));
    }

    /**
     * GET /api/public/sitemap: every public address.
     */
    public function sitemap(): JsonResponse
    {
        return response()->json($this->cache->remember('sitemap', [], fn (): array => $this->sitemap->entries()));
    }

    /**
     * GET /api/public/zoeken?q=: trips, posts and pages that match the term.
     */
    public function search(Request $request): JsonResponse
    {
        $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);
        $term = trim($request->string('q')->value());

        // Free-form input: not cached (the number of cache items must not follow what a visitor types); the limit applies.
        return response()->json($this->search->search($term));
    }

    /**
     * GET /api/public/doorverwijzing?pad=/oud/: where an old address leads (301 or 302), or 404.
     */
    public function redirect(Request $request): JsonResponse
    {
        $request->validate(['pad' => ['required', 'string', 'max:500', 'starts_with:/', 'regex:/^\S+$/', 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u']]);
        $path = $request->string('pad')->value();
        $found = $this->cache->rememberFound('redirect', ['path' => $path], fn (): ?array => $this->redirectOf($path));

        return $found === null ? $this->notFound() : response()->json($found);
    }

    /**
     * POST /api/public/doorverwijzing/treffer {pad}: counts one use of a redirect (for the list in Beheer). Only the
     * public site itself (shared site token) may count; anyone else gets 403, so the numbers cannot be polluted.
     */
    public function redirectHit(Request $request): JsonResponse
    {
        if (! VisitorAddress::isSite($request)) {
            return response()->json(['message' => 'Alleen de website zelf mag treffers tellen.'], 403);
        }
        $request->validate(['pad' => ['required', 'string', 'max:500', 'starts_with:/', 'regex:/^\S+$/', 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u']]);
        Redirect::query()->where('from_path', $request->string('pad')->value())
            ->update(['hits' => DB::raw('hits + 1'), 'last_hit_at' => now()]);

        return response()->json(null, 204);
    }

    /**
     * POST /api/public/niet-gevonden {pad, herkomst?}: counts one visit to an address of the site that was not found
     * (the 404 log in Beheer). Only the public site itself (shared site token) may write; anyone else gets 403.
     */
    public function notFoundHit(Request $request): JsonResponse
    {
        if (! VisitorAddress::isSite($request)) {
            return response()->json(['message' => 'Alleen de website zelf mag het logboek aanvullen.'], 403);
        }
        $request->validate([
            'pad' => ['required', 'string', 'max:500', 'starts_with:/', 'regex:/^\S+$/', 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u'],
            'herkomst' => ['sometimes', 'nullable', 'string', 'max:500', 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u'],
        ]);
        $referrer = $request->input('herkomst');
        $this->notFoundLog->record($request->string('pad')->value(), is_string($referrer) ? $referrer : null);

        return response()->json(null, 204);
    }

    /**
     * @return array{to_url: string, status: int}|null
     */
    private function redirectOf(string $path): ?array
    {
        $redirect = Redirect::query()->where('from_path', $path)->first(['to_url', 'status']);

        // Rows from before the target rule may hold an unsafe target (`//host`): such a row does not redirect.
        return $redirect === null || ! Redirect::isSafeTarget($redirect->to_url) ? null : ['to_url' => $redirect->to_url, 'status' => $redirect->status];
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['message' => 'Niet gevonden.'], 404);
    }
}
