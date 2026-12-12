<?php

namespace App\Domains\Cms;

/**
 * Input of POST /api/faq/categorieen and PATCH /api/faq/categorieen/{category}.
 */
class FaqCategoryRequest extends CmsRequest
{
    protected array $texts = ['name'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => [$this->needed(), 'string', 'max:120', 'not_regex:/[<>\x{0000}-\x{001F}\x{007F}]/u'],
            'sort_order' => ['sometimes', 'integer', 'between:-999999,999999'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'naam', 'sort_order' => 'volgorde'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.not_regex' => 'Gebruik geen < of > en geen regeleinden in de naam.'];
    }
}
