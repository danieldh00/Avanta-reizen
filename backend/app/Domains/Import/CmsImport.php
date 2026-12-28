<?php

namespace App\Domains\Import;

use App\Domains\Cms\Faq;
use App\Domains\Cms\FaqCategory;
use App\Domains\Cms\ListHeader;
use App\Domains\Cms\ListPage;
use App\Domains\Cms\PostTerm;
use App\Domains\Cms\PostTermKind;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The small CMS content of the old site: FAQ (per category page), the headers of the five list pages and the blog
 * categories and tags. A question or term changed in the CRM is never overwritten; a list header only gets
 * its photo (the seeded texts stay) unless --update is given.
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
            $keys = [];
            foreach ($category['items'] as $index => $item) {
                $key = self::faqKey($category['slug'], $item['question']);
                if (in_array($key, $keys, true)) {
                    $this->context->report->count('faq-vraag', 'overgeslagen');

                    continue;
                }
                $keys[] = $key;
                $this->faq($key, $item, $categoryId, $index);
            }
            $this->reportGone($category['slug'], $keys);
        }
    }

    /** A question is known by its category and its text, not by its place in the list, which shifts. */
    private static function faqKey(string $categorySlug, string $question): string
    {
        return ImportText::slug($categorySlug).':'.hash('sha256', mb_strtolower(ImportText::line($question)));
    }

    /**
     * A question that is gone or reworded on the old site stays here; the office decides whether it can go.
     *
     * @param  list<string>  $keys
     */
    private function reportGone(string $categorySlug, array $keys): void
    {
        $ids = $this->context->ledger->gone('faq-vraag', ImportText::slug($categorySlug).':', $keys);
        foreach (Faq::query()->whereKey($ids)->orderBy('sort_order')->get(['id', 'question']) as $faq) {
            $this->context->report->warn("FAQ-vraag \"{$faq->question}\" staat niet meer zo op de oude site (weg of anders geformuleerd) en blijft hier staan; kijk of hij weg kan.", true);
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
    private function faq(string $key, array $item, ?string $categoryId, int $sortOrder): void
    {
        $question = mb_substr(ImportText::line($item['question']), 0, 300);
        $source = new ImportSource('faq-vraag', $key, "FAQ-vraag \"{$question}\"", [...$item, 'position' => $sortOrder]);
        $recordId = $this->context->ledger->recordId($source);
        // Without a record: a question from an older run, or the same one made in the CRM. A row that belongs to
        // another record is the same question in another category; the own category goes first.
        $existing = $recordId !== null ? Faq::query()->find($recordId)
            : Faq::query()->whereRaw('lower(question) = lower(?)', [$question])
                ->whereNotIn('id', ImportRecord::query()->where('kind', 'faq-vraag')->select('record_id'))
                ->orderByRaw('category_id IS NOT DISTINCT FROM ?::uuid DESC', [$categoryId])->orderBy('created_at')->first();
        $outcome = $this->context->ledger->decide($source, $existing, true, managed: $existing?->managed_in_crm === true);
        if (! $outcome->writes()) {
            if ($outcome === ImportOutcome::Kept && $existing !== null && ! $this->context->dryRun) {
                $this->context->ledger->kept($source, $existing->id);
            }

            return;
        }
        $missingBefore = $this->context->photos->missing();
        $answer = $this->context->html->clean($item['answer_html'], $source->name);
        if ($this->context->dryRun || $categoryId === null) {
            return;
        }
        if ($existing === null && Faq::query()->count() >= Faq::MAX) {
            $this->context->report->warn("FAQ-vraag \"{$question}\" overgeslagen: het maximum is bereikt.");

            return;
        }
        $complete = $this->context->photos->missing() === $missingBefore;
        DB::transaction(function () use ($existing, $question, $answer, $categoryId, $sortOrder, $source, $complete): void {
            if (! $this->context->ledger->confirm($source, $existing)) {
                return;
            }
            $row = $existing ?? new Faq;
            $row->forceFill([
                'slug' => $existing->slug ?? $this->faqSlug($question),
                'question' => $question,
                'answer_html' => $answer,
                'category_id' => $existing->category_id ?? $categoryId,
                'sort_order' => $sortOrder,
                'managed_in_crm' => false,
            ])->save();
            $this->context->ledger->written($source, $row->id, $complete);
        });
    }

    /** A free anchor made from the question, like the CRM makes it. */
    private function faqSlug(string $question): string
    {
        $base = trim(Str::limit(Str::slug($question), 80, ''), '-') ?: 'vraag';
        $slug = $base;
        for ($suffix = 2; Faq::query()->where('slug', $slug)->exists(); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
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
            // The seeded header holds the texts; without --update only a missing photo is filled in.
            $imageId = $this->context->photos->id($header['image']);
            $outcome = $this->context->update ? 'bijwerken' : ($row->image_media_id === null && $imageId !== null ? 'bijwerken' : 'bestaat al');
            $this->context->report->count('lijstkop', $outcome);
            if ($outcome === 'bestaat al') {
                continue;
            }
            $values = ['image_media_id' => $imageId ?? $row->image_media_id];
            if ($this->context->update) {
                $values += [
                    'pretitle' => mb_substr($header['pretitle'], 0, 120),
                    'title' => mb_substr($header['title'], 0, 120),
                    'introduction' => $page === ListPage::Booking ? '' : mb_substr($header['introduction'], 0, 400),
                ];
            }
            if (! $this->context->dryRun) {
                $row->forceFill($values)->save();
            }
        }
    }

    /**
     * @param  list<array{legacy_id: int|null, slug: string, name: string, intro: string, image: string|null}>  $terms
     * @return array<string, string> the id here per "kind:old slug", and for a category also per "naam:old name"
     */
    public function terms(PostTermKind $kind, array $terms): array
    {
        $ids = [];
        $label = $kind === PostTermKind::Category ? 'blogcategorie' : 'blogtag';
        foreach ($terms as $position => $term) {
            $slug = ImportText::slug($term['slug']);
            if ($slug === '' || $term['name'] === '') {
                $this->context->report->count($label, 'overgeslagen');

                continue;
            }
            $id = $this->term($kind, $label, $slug, $term, $position);
            if ($id !== null) {
                $ids[$kind->value.':'.$slug] = $id;
                if ($kind === PostTermKind::Category) {
                    $ids['naam:'.mb_strtolower($term['name'])] = $id;
                }
            }
        }

        return $ids;
    }

    /**
     * @param  array{legacy_id: int|null, slug: string, name: string, intro: string, image: string|null}  $term
     * @return string|null the id of the row here, if there is one
     */
    private function term(PostTermKind $kind, string $label, string $slug, array $term, int $position): ?string
    {
        $existing = $this->context->find(PostTerm::query()->where('kind', $kind->value), 'legacy_term', $term['legacy_id'], 'slug', $slug);
        $source = new ImportSource($label, (string) ($term['legacy_id'] ?? $slug), "{$label} {$slug}", $term);
        $outcome = $this->context->ledger->decide($source, $existing, $existing?->legacy_term !== null);
        if (! $outcome->writes()) {
            if ($existing !== null && ! $this->context->dryRun && $outcome !== ImportOutcome::Unchanged) {
                if ($outcome === ImportOutcome::Linked) {
                    $existing->forceFill(['legacy_term' => $term['legacy_id']])->save();
                }
                $this->context->ledger->kept($source, $existing->id);
            }

            return $existing?->id;
        }
        $missingBefore = $this->context->photos->missing();
        $imageId = $this->context->photos->id($term['image']);
        if ($this->context->dryRun) {
            return $existing?->id;
        }
        if ($existing === null && PostTerm::query()->where('kind', $kind->value)->count() >= PostTerm::MAX_PER_KIND) {
            $this->context->report->warn("{$label} {$slug} overgeslagen: het maximum is bereikt.");

            return null;
        }
        $complete = $this->context->photos->missing() === $missingBefore;

        return DB::transaction(function () use ($existing, $kind, $slug, $term, $position, $imageId, $source, $complete): ?string {
            if (! $this->context->ledger->confirm($source, $existing)) {
                return $existing !== null && PostTerm::query()->whereKey($existing->id)->exists() ? $existing->id : null;
            }
            $row = $existing ?? new PostTerm(['kind' => $kind, 'slug' => $this->context->freeSlug(PostTerm::query()->where('kind', $kind->value), 'slug', $slug, $kind->prefix().$term['slug'].'/')]);
            $row->forceFill([
                'legacy_term' => $term['legacy_id'],
                'name' => mb_substr($term['name'], 0, 100),
                'intro' => mb_substr($term['intro'], 0, 1000),
                'image_media_id' => $imageId ?? $row->image_media_id,
                'sort_order' => $position * 10,
            ])->save();
            $this->context->moved($kind->prefix().$term['slug'].'/', $kind->prefix().$row->slug.'/');
            $this->context->ledger->written($source, $row->id, $complete);

            return $row->id;
        });
    }
}
