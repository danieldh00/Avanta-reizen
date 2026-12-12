<?php

namespace App\Domains\Cms;

/**
 * The JSON shape of FAQ categories and questions: explicitly chosen fields only.
 */
final class FaqPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function category(FaqCategory $category): array
    {
        $count = $category->getAttribute('questions_count');

        return [
            'id' => $category->id,
            'name' => $category->name,
            'sort_order' => $category->sort_order,
            'question_count' => is_int($count) ? $count : 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function summary(Faq $faq): array
    {
        return [
            'id' => $faq->id,
            'slug' => $faq->slug,
            'question' => $faq->question,
            'category_id' => $faq->category_id,
            'sort_order' => $faq->sort_order,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(Faq $faq): array
    {
        return self::summary($faq) + [
            'answer_html' => $faq->answer_html,
            'updated_at' => $faq->updated_at->toIso8601String(),
        ];
    }
}
