<?php

namespace App\Domains\Cms;

/**
 * Input of PATCH /api/lijstpaginas/{header}: only the fields that change; the title stays filled.
 */
class ListHeaderRequest extends CmsRequest
{
    protected array $texts = ['pretitle', 'title', 'introduction'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'pretitle' => ['sometimes', 'nullable', 'string', 'max:120', self::ONE_LINE],
            'title' => ['sometimes', 'required', 'string', 'max:120', self::ONE_LINE],
            'introduction' => ['sometimes', 'nullable', 'string', 'max:400', self::MULTI_LINE],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['pretitle' => 'bovenregel', 'title' => 'titel', 'introduction' => 'inleiding'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['title.required' => 'Vul een titel in.'];
    }
}
