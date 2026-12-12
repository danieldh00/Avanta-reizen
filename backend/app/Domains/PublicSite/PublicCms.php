<?php

namespace App\Domains\PublicSite;

use App\Domains\Cms\Faq;
use App\Domains\Cms\FaqCategory;
use App\Domains\Cms\ListHeader;
use App\Domains\Cms\MenuItem;
use App\Domains\Cms\MenuName;

/**
 * Read model of the small CMS parts for the public site (/api/public/faq, /menus, /lijstkoppen).
 */
final class PublicCms
{
    public function __construct(private readonly PublicImages $images) {}

    /**
     * The questions per category, in the order of the site: categories by sort order, questions by sort order.
     *
     * @return array{categories: list<array{name: string, questions: list<array{slug: string, question: string, answer_html: string}>}>}
     */
    public function faq(): array
    {
        $questions = Faq::query()->orderBy('sort_order')->orderBy('question')->limit(Faq::MAX)->get()->groupBy('category_id');
        $categories = [];
        foreach (FaqCategory::query()->orderBy('sort_order')->orderBy('name')->get() as $category) {
            $own = [];
            foreach ($questions->get($category->id, []) as $faq) {
                $own[] = ['slug' => $faq->slug, 'question' => $faq->question, 'answer_html' => $faq->answer_html];
            }
            if ($own !== []) {
                $categories[] = ['name' => $category->name, 'questions' => $own];
            }
        }

        return ['categories' => $categories];
    }

    /**
     * The main menu (with sub items) and the footer menu.
     *
     * @return array{main: list<array{label: string, href: string, children: list<array{label: string, href: string}>}>, footer: list<array{label: string, href: string}>}
     */
    public function menus(): array
    {
        $children = [];
        $main = [];
        $footer = [];
        foreach (MenuItem::query()->orderBy('sort_order')->orderBy('label')->limit(MenuItem::MAX_PER_MENU * 3)->get() as $item) {
            $entry = ['label' => $item->label, 'href' => $item->href];
            if ($item->parent_id !== null) {
                $children[$item->parent_id][] = $entry;
            } elseif ($item->menu === MenuName::Main) {
                $main[$item->id] = $entry;
            } else {
                $footer[] = $entry;
            }
        }

        return [
            'main' => array_map(fn (string $id): array => $main[$id] + ['children' => $children[$id] ?? []], array_keys($main)),
            'footer' => $footer,
        ];
    }

    /**
     * The headers of the list pages, keyed by page (reis, reisleider, blog, faq, aanmelden).
     *
     * @return array<string, array<string, mixed>>
     */
    public function headers(): array
    {
        $rows = [];
        foreach (ListHeader::query()->get() as $header) {
            $rows[$header->key->value] = [
                'key' => $header->key->value,
                'pretitle' => $header->pretitle,
                'title' => $header->title,
                'introduction' => $header->introduction,
                'image' => $header->image_media_id,
            ];
        }

        return array_combine(array_keys($rows), $this->images->attach(array_values($rows), ['image']));
    }
}
