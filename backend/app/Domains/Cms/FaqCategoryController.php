<?php

namespace App\Domains\Cms;

use App\Domains\Pages\Blocks\StoredBlocks;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * /api/faq/categorieen: create, change and delete FAQ categories. A category with questions cannot be deleted; the
 * questions move first. Names are unique regardless of case.
 */
class FaqCategoryController
{
    public function __construct(private readonly CmsWrites $writes, private readonly StoredBlocks $blocks) {}

    public function store(FaqCategoryRequest $request): JsonResponse
    {
        $values = $request->values();
        $category = $this->saving(fn (): FaqCategory => DB::transaction(function () use ($request, $values): FaqCategory {
            $this->writes->lockList('faq-categories');
            $this->writes->guardCount(FaqCategory::query()->count(), FaqCategory::MAX, 'name', 'Er zijn hoogstens '.FaqCategory::MAX.' categorieën.');
            $category = FaqCategory::create($values);
            $this->writes->record('faq_category.created', $request, $category);

            return $category;
        }));

        return response()->json(FaqPresenter::category($category->loadCount('questions')), 201);
    }

    public function update(FaqCategoryRequest $request, FaqCategory $category): JsonResponse
    {
        $values = $request->values();
        $this->saving(fn () => DB::transaction(function () use ($request, $category, $values): void {
            // Locked and read again: two renames at the same time run one after the other, each from the current name.
            $category = FaqCategory::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();
            $oldName = $category->name;
            $category->fill($values);
            if ($category->isDirty()) {
                $category->save();
                if ($category->name !== $oldName) {
                    $this->blocks->renameFaqCategory($oldName, $category->name);
                }
                $this->writes->record('faq_category.updated', $request, $category, ['fields' => implode(',', array_keys($values))]);
            }
        }));

        return response()->json(FaqPresenter::category($category->refresh()->loadCount('questions')));
    }

    public function destroy(Request $request, FaqCategory $category): Response
    {
        DB::transaction(function () use ($request, $category): void {
            $locked = FaqCategory::query()->whereKey($category->id)->lockForUpdate()->first();
            if ($locked === null) {
                return;
            }
            if (Faq::query()->where('category_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['category' => 'Deze categorie heeft nog vragen. Verplaats of verwijder die eerst.']);
            }
            $locked->delete();
            $this->writes->record('faq_category.deleted', $request, $locked, ['name' => $locked->name]);
        });

        return response()->noContent();
    }

    /**
     * Runs a save and turns a duplicate name (the unique index on lower(name)) into a field error.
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
            throw ValidationException::withMessages(['name' => 'Deze categorie bestaat al.']);
        }
    }
}
