<?php

namespace App\Domains\Cms;

use App\Domains\Blog\Post;
use App\Domains\Redirects\RedirectRegistry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * /api/blog/categorieen-en-tags: list, create, show, change and delete blog categories and tags, and choose their
 * photo. An empty slug is made from the name; slugs are unique per kind. A changed slug and a deleted term leave a
 * redirect, so old links keep working.
 */
class PostTermController
{
    public function __construct(private readonly CmsWrites $writes, private readonly RedirectRegistry $redirects) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['soort' => ['sometimes', Rule::enum(PostTermKind::class)]]);
        $terms = PostTerm::query()
            ->when($request->filled('soort'), fn ($query) => $query->where('kind', $request->string('soort')->value()))
            ->orderBy('kind')->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'kind', 'slug', 'name', 'sort_order']);

        return response()->json(['data' => $terms->map(self::summary(...))->all(), 'max_per_kind' => PostTerm::MAX_PER_KIND]);
    }

    public function show(PostTerm $term): JsonResponse
    {
        return response()->json($this->detail($term));
    }

    public function store(PostTermRequest $request): JsonResponse
    {
        $values = $request->values();
        $term = $this->saving(fn (): PostTerm => DB::transaction(function () use ($request, $values): PostTerm {
            $kind = PostTermKind::from(is_string($values['kind']) ? $values['kind'] : '');
            $this->writes->lockList('post-terms:'.$kind->value);
            $this->writes->guardCount(PostTerm::query()->where('kind', $kind->value)->count(), PostTerm::MAX_PER_KIND, 'name',
                'Er zijn hoogstens '.PostTerm::MAX_PER_KIND.' '.$kind->plural().'.');
            $term = PostTerm::create($values);
            $this->writes->record('post_term.created', $request, $term, ['kind' => $kind->value]);

            return $term;
        }));

        return response()->json($this->detail($term->refresh()), 201);
    }

    public function update(PostTermRequest $request, PostTerm $term): JsonResponse
    {
        $values = $request->values();
        $this->saving(fn () => DB::transaction(function () use ($request, $term, $values): void {
            $oldPath = $term->ownPublicPath();
            $term->fill($values);
            if ($term->isDirty()) {
                $term->save();
                $this->redirects->recordMove($oldPath, $term->ownPublicPath(), 'Blogcategorie of tag kreeg een ander adres', CmsWrites::actor($request));
                $this->writes->record('post_term.updated', $request, $term, ['fields' => implode(',', array_keys($values))]);
            }
        }));

        return response()->json($this->detail($term->refresh()));
    }

    public function destroy(Request $request, PostTerm $term): Response
    {
        DB::transaction(function () use ($request, $term): void {
            if (PostTerm::query()->whereKey($term->id)->delete() === 1) {
                $this->writes->record('post_term.deleted', $request, $term, ['kind' => $term->kind->value, 'slug' => $term->slug]);
                $this->redirects->recordMove($term->ownPublicPath(), Post::OVERVIEW, 'Blogcategorie of tag verwijderd', CmsWrites::actor($request));
            }
        });

        return response()->noContent();
    }

    public function image(Request $request, PostTerm $term): JsonResponse
    {
        $this->writes->setPhoto($request, $term, 'post_term.image_set');

        return response()->json($this->detail($term->refresh()));
    }

    /**
     * @return array<string, mixed>
     */
    private static function summary(PostTerm $term): array
    {
        return [
            'id' => $term->id,
            'kind' => $term->kind->value,
            'slug' => $term->slug,
            'name' => $term->name,
            'sort_order' => $term->sort_order,
            'path' => $term->ownPublicPath(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(PostTerm $term): array
    {
        return self::summary($term) + [
            'intro' => $term->intro,
            'image' => $this->writes->photo($term->image_media_id),
            'updated_at' => $term->updated_at->toIso8601String(),
        ];
    }

    /**
     * Runs a save and turns a slug taken at the same moment (unique kind + slug) into a field error.
     *
     * @template T
     *
     * @param  callable(): T  $save
     * @return T
     */
    private function saving(callable $save): mixed
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => 'Dit adres bestaat al.']);
        }
    }
}
