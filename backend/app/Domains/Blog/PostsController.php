<?php

namespace App\Domains\Blog;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * /api/blog (right "content"): the blog posts with their concept, versions, address, categories and tags and online
 * state. All changes go through PostEditor; a change of the concept sends the `draft_version` the editor loaded.
 */
class PostsController
{
    private const PAGE_SIZE = 50;

    private const STATUSES = ['alle', 'online', 'ingepland', 'offline', 'concept'];

    public function __construct(private readonly PostEditor $editor, private readonly PostPresenter $presenter) {}

    /**
     * GET /api/blog?zoek=&status=&pagina=: newest first (a post without date first); `status` filters online,
     * scheduled, offline or with an open concept.
     */
    public function index(Request $request): JsonResponse
    {
        $search = trim($request->string('zoek')->limit(100, '')->value());
        $status = in_array($request->query('status'), self::STATUSES, true) ? (string) $request->query('status') : 'alle';
        $page = max(1, min(10_000, $request->integer('pagina', 1)));
        $query = Post::query()->select(['id', 'slug', 'title', 'published', 'published_at', 'featured', 'draft', 'updated_at']);
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($inner) => $inner->where('title', 'ilike', $pattern)->orWhere('slug', 'ilike', $pattern)
                ->orWhereRaw("draft->>'title' ILIKE ?", [$pattern]));
        }
        match ($status) {
            'online' => $query->where('published', true)->where(fn ($inner) => $inner->whereNull('published_at')->orWhere('published_at', '<=', now())),
            'ingepland' => $query->where('published', true)->where('published_at', '>', now()),
            'offline' => $query->where('published', false),
            'concept' => $query->whereNotNull('draft'),
            default => null,
        };
        $paginator = $query->orderByRaw('published_at DESC NULLS FIRST')->orderBy('id')->paginate(self::PAGE_SIZE, page: $page);

        return response()->json([
            'items' => array_map(PostPresenter::summary(...), $paginator->items()),
            'page' => $paginator->currentPage(),
            'pages' => $paginator->lastPage(),
            'total' => $paginator->total(),
        ]);
    }

    /**
     * POST /api/blog {title, slug}: a new post, offline.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'title' => ['required', 'string', 'max:200', 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u'],
            'slug' => ['required', 'string', 'max:80'],
        ], [], ['title' => 'titel', 'slug' => 'adres']);
        $post = $this->editor->create(trim($request->string('title')->value()), trim($request->string('slug')->value()), self::actor($request));

        return response()->json($this->presenter->detail($post->refresh()), 201);
    }

    public function show(Post $post): JsonResponse
    {
        return response()->json($this->presenter->detail($post));
    }

    public function saveDraft(PostDraftRequest $request, Post $post): JsonResponse
    {
        $saved = $this->editor->saveDraft($post, $request->integer('draft_version'), $request->state(), self::actor($request));

        return response()->json($this->presenter->detail($saved));
    }

    public function discardDraft(Request $request, Post $post): JsonResponse
    {
        return response()->json($this->presenter->detail($this->editor->discardDraft($post, self::version($request), self::actor($request))));
    }

    public function publish(Request $request, Post $post): JsonResponse
    {
        $request->validate(['note' => ['nullable', 'string', 'max:200', 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u']], [], ['note' => 'notitie']);
        $saved = $this->editor->publish($post, self::version($request), trim($request->string('note')->value()), self::actor($request));

        return response()->json($this->presenter->detail($saved));
    }

    public function restore(Request $request, Post $post, string $revision): JsonResponse
    {
        $found = PostRevision::query()->where('post_id', $post->id)->whereKey($revision)->firstOrFail();

        return response()->json($this->presenter->detail($this->editor->restore($post, self::version($request), $found, self::actor($request))));
    }

    /**
     * PATCH /api/blog/{post}/adres {slug}.
     */
    public function changeSlug(Request $request, Post $post): JsonResponse
    {
        $request->validate(['slug' => ['required', 'string', 'max:80']], [], ['slug' => 'adres']);

        return response()->json($this->presenter->detail($this->editor->changeSlug($post, trim($request->string('slug')->value()), self::actor($request))));
    }

    /**
     * PATCH /api/blog/{post}/kenmerken {term_ids?, featured?}.
     */
    public function setDetails(Request $request, Post $post): JsonResponse
    {
        $request->validate([
            'term_ids' => ['sometimes', 'array', 'max:50'],
            'term_ids.*' => ['uuid', 'distinct'],
            'featured' => ['sometimes', 'boolean'],
        ], [], ['term_ids' => 'categorieën en tags', 'featured' => 'uitgelicht']);
        $termIds = $request->has('term_ids') ? array_values(array_filter((array) $request->input('term_ids'), 'is_string')) : null;
        $featured = $request->has('featured') ? $request->boolean('featured') : null;

        return response()->json($this->presenter->detail($this->editor->setDetails($post, $termIds, $featured, self::actor($request))));
    }

    public function setOnline(Request $request, Post $post): JsonResponse
    {
        $request->validate(['online' => ['required', 'boolean']]);

        return response()->json($this->presenter->detail($this->editor->setOnline($post, $request->boolean('online'), self::actor($request))));
    }

    public function destroy(Request $request, Post $post): Response
    {
        $this->editor->delete($post, self::actor($request));

        return response()->noContent();
    }

    private static function version(Request $request): int
    {
        $request->validate(['draft_version' => ['required', 'integer', 'min:0']]);

        return $request->integer('draft_version');
    }

    private static function actor(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : null;
    }
}
