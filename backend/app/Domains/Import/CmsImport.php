<?php

namespace App\Domains\Import;

use App\Domains\Cms\Faq;
use App\Domains\Cms\FaqCategory;
use App\Domains\Cms\ListHeader;
use App\Domains\Cms\ListPage;
use App\Domains\Cms\PostTerm;
use App\Domains\Cms\PostTermKind;
use Illuminate\Support\Facades\DB;

/**
 * The small CMS content of the old site: FAQ (per category page), the headers of the five list pages and the blog
<<<<<<< HEAD
 * categories and tags. A question changed in the CRM (managed_in_crm) is never overwritten; a list header only gets
 * its photo (the seeded texts stay) unless --update is given.
=======
 * categories and tags. A question changed in the CRM (managed_in_crm) is never overwritten; a list header is filled
 * only while it was never edited (or with --update).
>>>>>>> d6fc1b6affce09f6c19dc143b39ccfb89eeb04af
 */
final class CmsImport
{
    public function __construct(private readonly ImportContext $context) {}

    /**
     * @param  list<array{slug: string, name: string, items: list<array{question: string, answer_html: string}>}>  $categories
     */
    public function faqs(array $categories): void
    {
        foreach ($categories as $position => $category) {
            $name = mb_substr(trim((string) preg_replace('/[<>\x00-\x1F\x7F]/u', '', $category['name'])), 0, 120) ?: 'Algemeen';
            $categoryId = $this->faqCategory($name, ($position + 1) * 10);
            foreach ($category['items'] as $index => $item) {
                $this->faq(ImportText::slug($category['slug']).'-'.($index + 1), $item, $categoryId, $index);
            }
        }
    }

    private function faqCategory(string $name, int $sortOrder): ?string
    {
        $existing = FaqCategory::query()->whereRaw('lower(name) = lower(?)', [$name])->first();
        $this->context->report->count('faq-categorie', $existing === null ? 'nieuw' : 'bestaat al');
        if ($existing !== null || $this->context->dryRun) {
            return $existing?->id;
        }
        if (FaqCategory::query()->count() >= FaqCategory::MAX) {
            $this->context->report->warn("FAQ-categorie {$name} overgeslagen: het maximum is bereikt.");

            return null;
        }

        return FaqCategory::query()->create(['name' => $name, 'sort_order' => $sortOrder])->id;
    }

    /**
     * @param  array{question: string, answer_html: string}  $item
     */
    private function faq(string $slug, array $item, ?string $categoryId, int $sortOrder): void
    {
        $existing = Faq::query()->where('slug', $slug)->first();
        $outcome = $existing?->managed_in_crm === true ? 'bestaat al' : $this->context->outcome($existing, true);
        $this->context->report->count('faq-vraag', $outcome);
        if ($outcome === 'bestaat al') {
            return;
        }
        $answer = $this->context->html->clean($item['answer_html']);
        if ($this->context->dryRun || $categoryId === null) {
            return;
        }
        if ($existing === null && Faq::query()->count() >= Faq::MAX) {
            $this->context->report->warn("FAQ-vraag {$slug} overgeslagen: het maximum is bereikt.");

            return;
        }
        $row = $existing ?? new Faq;
        $row->forceFill([
            'slug' => $slug,
            'question' => mb_substr(ImportText::line($item['question']), 0, 300),
            'answer_html' => $answer,
            'category_id' => $categoryId,
            'sort_order' => $sortOrder,
            'managed_in_crm' => false,
        ])->save();
    }

    /**
     * @param  array<string, array{pretitle: string, title: string, image: string|null, introduction: string}>  $headers  per list page key
     */
    public function listHeaders(array $headers): void
    {
        foreach ($headers as $key => $header) {
            $page = ListPage::tryFrom($key);
            $row = $page === null ? null : ListHeader::query()->find($page->value);
            if ($row === null || $header['title'] === '') {
                continue;
            }
<<<<<<< HEAD
            // The seeded header holds the texts; without --update only a missing photo is filled in.
            $imageId = $this->context->photos->id($header['image']);
            $outcome = $this->context->update ? 'bijwerken' : ($row->image_media_id === null && $imageId !== null ? 'bijwerken' : 'bestaat al');
=======
            $untouched = $row->updated_at->equalTo($row->created_at);
            $outcome = $this->context->update || $untouched ? 'bijwerken' : 'bestaat al';
>>>>>>> d6fc1b6affce09f6c19dc143b39ccfb89eeb04af
            $this->context->report->count('lijstkop', $outcome);
            if ($outcome === 'bestaat al') {
                continue;
            }
<<<<<<< HEAD
            $values = ['image_media_id' => $imageId ?? $row->image_media_id];
            if ($this->context->update) {
                $values += [
                    'pretitle' => mb_substr($header['pretitle'], 0, 120),
                    'title' => mb_substr($header['title'], 0, 120),
                    'introduction' => $page === ListPage::Booking ? '' : mb_substr($header['introduction'], 0, 400),
                ];
            }
=======
            $values = [
                'pretitle' => mb_substr($header['pretitle'], 0, 120),
                'title' => mb_substr($header['title'], 0, 120),
                'introduction' => $page === ListPage::Booking ? '' : mb_substr($header['introduction'], 0, 400),
                'image_media_id' => $this->context->photos->id($header['image']) ?? $row->image_media_id,
            ];
>>>>>>> d6fc1b6affce09f6c19dc143b39ccfb89eeb04af
            if (! $this->context->dryRun) {
                $row->forceFill($values)->save();
            }
        }
    }

    /**
     * @param  list<array{legacy_id: int|null, slug: string, name: string, intro: string, image: string|null}>  $terms
     */
    public function terms(PostTermKind $kind, array $terms): void
    {
        $label = $kind === PostTermKind::Category ? 'blogcategorie' : 'blogtag';
        foreach ($terms as $position => $term) {
            $slug = ImportText::slug($term['slug']);
            if ($slug === '' || $term['name'] === '') {
                $this->context->report->count($label, 'overgeslagen');

                continue;
            }
<<<<<<< HEAD
            $existing = $this->context->find(PostTerm::query()->where('kind', $kind->value), 'legacy_term', $term['legacy_id'], 'slug', $slug);
=======
            $existing = $term['legacy_id'] === null ? null : PostTerm::query()->where('legacy_term', $term['legacy_id'])->first();
            $existing ??= PostTerm::query()->where('kind', $kind->value)->where('slug', $slug)->first();
>>>>>>> d6fc1b6affce09f6c19dc143b39ccfb89eeb04af
            $outcome = $this->context->outcome($existing, $existing?->legacy_term !== null);
            $this->context->report->count($label, $outcome);
            if ($outcome === 'bestaat al') {
                continue;
            }
            $imageId = $this->context->photos->id($term['image']);
            if ($this->context->dryRun) {
                continue;
            }
            if ($existing === null && PostTerm::query()->where('kind', $kind->value)->count() >= PostTerm::MAX_PER_KIND) {
                $this->context->report->warn("{$label} {$slug} overgeslagen: het maximum is bereikt.");

                continue;
            }
            DB::transaction(function () use ($existing, $kind, $slug, $term, $position, $imageId): void {
<<<<<<< HEAD
                $row = $existing ?? new PostTerm(['kind' => $kind, 'slug' => $this->context->freeSlug(PostTerm::query()->where('kind', $kind->value), 'slug', $slug, $kind->prefix().$term['slug'].'/')]);
=======
                $row = $existing ?? new PostTerm(['kind' => $kind, 'slug' => $slug]);
>>>>>>> d6fc1b6affce09f6c19dc143b39ccfb89eeb04af
                $row->forceFill([
                    'legacy_term' => $term['legacy_id'],
                    'name' => mb_substr($term['name'], 0, 100),
                    'intro' => mb_substr($term['intro'], 0, 1000),
                    'image_media_id' => $imageId ?? $row->image_media_id,
                    'sort_order' => $position * 10,
                ])->save();
<<<<<<< HEAD
                $this->context->moved($kind->prefix().$term['slug'].'/', $kind->prefix().$row->slug.'/');
=======
>>>>>>> d6fc1b6affce09f6c19dc143b39ccfb89eeb04af
            });
        }
    }
}
