<?php

namespace App\Domains\Cms;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * /api/faq: all categories and questions in one answer (at most 50 and 500), and create, show, change and delete a
 * question. The answer is formatted text, always cleaned by HtmlSanitizer before it is saved.
 */
class FaqController
{
    public function __construct(private readonly CmsWrites $writes) {}

    public function index(): JsonResponse
    {
        $categories = FaqCategory::query()->withCount('questions')->orderBy('sort_order')->orderBy('name')->get();
        $questions = Faq::query()->orderBy('sort_order')->orderBy('question')
            ->get(['id', 'slug', 'question', 'category_id', 'sort_order']);

        return response()->json([
            'categories' => $categories->map(FaqPresenter::category(...))->all(),
            'questions' => $questions->map(FaqPresenter::summary(...))->all(),
        ]);
    }

    public function show(Faq $faq): JsonResponse
    {
        return response()->json(FaqPresenter::detail($faq));
    }

    public function store(FaqRequest $request): JsonResponse
    {
        $values = $request->values();
        $faq = DB::transaction(function () use ($request, $values): Faq {
            $this->writes->lockList('faqs');
            $this->writes->guardCount(Faq::query()->count(), Faq::MAX, 'question', 'Er zijn hoogstens '.Faq::MAX.' vragen.');
            $this->lockCategory($values['category_id'] ?? null);
            $faq = new Faq($values);
            $faq->slug = $this->freeSlug(is_string($values['question'] ?? null) ? $values['question'] : '');
            $faq->managed_in_crm = true;
            $faq->save();
            $this->writes->record('faq.created', $request, $faq);

            return $faq;
        });

        return response()->json(FaqPresenter::detail($faq->refresh()), 201);
    }

    public function update(FaqRequest $request, Faq $faq): JsonResponse
    {
        $values = $request->values();
        DB::transaction(function () use ($request, $faq, $values): void {
            if (array_key_exists('category_id', $values)) {
                $this->lockCategory($values['category_id']);
            }
            $faq->fill($values);
            if ($faq->isDirty()) {
                $faq->managed_in_crm = true;
                $faq->save();
                $this->writes->record('faq.updated', $request, $faq, ['fields' => implode(',', array_keys($values))]);
            }
        });

        return response()->json(FaqPresenter::detail($faq->refresh()));
    }

    public function destroy(Request $request, Faq $faq): Response
    {
        DB::transaction(function () use ($request, $faq): void {
            if (Faq::query()->whereKey($faq->id)->delete() === 1) {
                $this->writes->record('faq.deleted', $request, $faq, ['question' => Str::limit($faq->question, 120)]);
            }
        });

        return response()->noContent();
    }

    /**
     * Locks the chosen category FOR SHARE, so it cannot be deleted before the question is saved.
     */
    private function lockCategory(mixed $categoryId): void
    {
        if (! is_string($categoryId) || ! FaqCategory::query()->whereKey($categoryId)->sharedLock()->exists()) {
            throw ValidationException::withMessages(['category_id' => 'Kies een categorie.']);
        }
    }

    /**
     * A free slug made from the question (at most 80 characters), with -2, -3, … when it is taken. Runs under the
     * list lock, so two new questions with the same text cannot pick the same slug.
     */
    private function freeSlug(string $question): string
    {
        $base = trim(Str::limit(Str::slug($question), 80, ''), '-');
        $base = $base === '' ? 'vraag' : $base;
        $taken = Faq::query()->where('slug', $base)->orWhere('slug', 'like', $base.'-%')->pluck('slug')->all();
        $slug = $base;
        for ($suffix = 2; in_array($slug, $taken, true); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }
}
