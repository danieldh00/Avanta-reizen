<?php

namespace App\Domains\Pages;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * /api/paginas (right "content"): the pages of the site with their concept, versions, address and online state. All
 * changes go through PageEditor; a change of the concept sends the `draft_version` the editor loaded.
 */
class PagesController
{
    /** Most pages in the list (the site has about a hundred). */
    private const LIST_MAX = 1000;

    public function __construct(private readonly PageEditor $editor, private readonly PagePresenter $presenter) {}

    /**
     * GET /api/paginas?zoek=: all pages by path; `zoek` searches path and title.
     */
    public function index(Request $request): JsonResponse
    {
        $search = trim($request->string('zoek')->limit(100, '')->value());
        $query = Page::query()->select(['id', 'path', 'title', 'published', 'draft', 'updated_at'])->orderBy('path');
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($inner) => $inner->where('path', 'ilike', $pattern)->orWhere('title', 'ilike', $pattern)
                ->orWhereRaw("draft->>'title' ILIKE ?", [$pattern]));
        }

        return response()->json(['items' => $query->limit(self::LIST_MAX)->get()->map(PagePresenter::summary(...))->all()]);
    }

    /**
     * POST /api/paginas {title, slug, parent_id?, homepage?}: a new page, offline.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'title' => ['required', 'string', 'max:200', 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u'],
            'homepage' => ['sometimes', 'boolean'],
            'slug' => [Rule::requiredIf(! $request->boolean('homepage')), 'nullable', 'string', 'max:80'],
            'parent_id' => ['nullable', 'uuid', Rule::exists('pages', 'id')],
        ], ['parent_id.exists' => 'Deze pagina bestaat niet (meer).'], ['title' => 'titel', 'slug' => 'adres', 'parent_id' => 'bovenliggende pagina']);
        $parent = $request->filled('parent_id') ? Page::query()->find($request->string('parent_id')->value()) : null;
        $page = $this->editor->create(trim($request->string('title')->value()), trim($request->string('slug')->value()), $parent,
            $request->boolean('homepage'), self::actor($request));

        return response()->json($this->presenter->detail($page->refresh()), 201);
    }

    public function show(Page $page): JsonResponse
    {
        return response()->json($this->presenter->detail($page));
    }

    /**
     * PUT /api/paginas/{page}/concept: replaces the concept.
     */
    public function saveDraft(PageDraftRequest $request, Page $page): JsonResponse
    {
        $saved = $this->editor->saveDraft($page, $request->integer('draft_version'), $request->state(), self::actor($request));

        return response()->json($this->presenter->detail($saved));
    }

    /**
     * DELETE /api/paginas/{page}/concept {draft_version}: throws the concept away.
     */
    public function discardDraft(Request $request, Page $page): JsonResponse
    {
        $saved = $this->editor->discardDraft($page, self::version($request), self::actor($request));

        return response()->json($this->presenter->detail($saved));
    }

    /**
     * POST /api/paginas/{page}/publiceren {draft_version, note?}: puts the editable state online as a new version.
     */
    public function publish(Request $request, Page $page): JsonResponse
    {
        $request->validate(['note' => ['nullable', 'string', 'max:200', 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u']], [], ['note' => 'notitie']);
        $saved = $this->editor->publish($page, self::version($request), trim($request->string('note')->value()), self::actor($request));

        return response()->json($this->presenter->detail($saved));
    }

    /**
     * POST /api/paginas/{page}/versies/{revision}/terugzetten {draft_version}: a version as the concept.
     */
    public function restore(Request $request, Page $page, string $revision): JsonResponse
    {
        $found = PageRevision::query()->where('page_id', $page->id)->whereKey($revision)->firstOrFail();
        $saved = $this->editor->restore($page, self::version($request), $found, self::actor($request));

        return response()->json($this->presenter->detail($saved));
    }

    /**
     * PATCH /api/paginas/{page}/adres {slug, parent_id?}: a new address (with 301s).
     */
    public function move(Request $request, Page $page): JsonResponse
    {
        $request->validate([
            'slug' => ['required', 'string', 'max:80'],
            'parent_id' => ['nullable', 'uuid', Rule::exists('pages', 'id')],
        ], ['parent_id.exists' => 'Deze pagina bestaat niet (meer).'], ['slug' => 'adres', 'parent_id' => 'bovenliggende pagina']);
        $parent = $request->filled('parent_id') ? Page::query()->find($request->string('parent_id')->value()) : null;
        $moved = $this->editor->move($page, trim($request->string('slug')->value()), $parent, self::actor($request));

        return response()->json($this->presenter->detail($moved));
    }

    /**
     * PATCH /api/paginas/{page}/online {online}: online or offline.
     */
    public function setOnline(Request $request, Page $page): JsonResponse
    {
        $request->validate(['online' => ['required', 'boolean']]);

        return response()->json($this->presenter->detail($this->editor->setOnline($page, $request->boolean('online'), self::actor($request))));
    }

    public function destroy(Request $request, Page $page): Response
    {
        $this->editor->delete($page, self::actor($request));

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
