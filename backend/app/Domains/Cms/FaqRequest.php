<?php

namespace App\Domains\Cms;

use App\Support\Html\HtmlSanitizer;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Input of POST /api/faq/vragen and PATCH /api/faq/vragen/{faq}. The answer is cleaned by HtmlSanitizer and must
 * still hold text afterwards.
 */
class FaqRequest extends CmsRequest
{
    public const MAX_ANSWER = 20_000;

    protected array $texts = ['question'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'question' => [$this->needed(), 'string', 'max:300', self::ONE_LINE],
            'category_id' => [$this->needed(), 'uuid', Rule::exists('faq_categories', 'id')],
            'answer_html' => [$this->needed(), 'string', 'max:'.self::MAX_ANSWER, self::MULTI_LINE],
            'sort_order' => ['sometimes', 'integer', 'between:-999999,999999'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['question' => 'vraag', 'category_id' => 'categorie', 'answer_html' => 'antwoord', 'sort_order' => 'volgorde'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['category_id.exists' => 'Kies een categorie.', 'category_id.uuid' => 'Kies een categorie.'];
    }

    /**
     * An answer of only empty tags counts as empty.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('answer_html') || ! $this->exists('answer_html')) {
                return;
            }
            if (! HtmlSanitizer::hasText($this->cleanAnswer())) {
                $validator->errors()->add('answer_html', 'Vul een antwoord in.');
            }
        }];
    }

    /**
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = parent::values();
        if (array_key_exists('answer_html', $values)) {
            $values['answer_html'] = $this->cleanAnswer();
        }

        return $values;
    }

    private function cleanAnswer(): string
    {
        $answer = $this->input('answer_html');

        return app(HtmlSanitizer::class)->clean(is_string($answer) ? $answer : '');
    }
}
