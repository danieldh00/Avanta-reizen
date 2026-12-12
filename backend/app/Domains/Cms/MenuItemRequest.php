<?php

namespace App\Domains\Cms;

use Illuminate\Validation\Rule;

/**
 * Input of POST /api/menus and PATCH /api/menus/{item}. An address is a path on this site (starts with /, not //)
 * or an https address, without spaces, quotes, angle brackets or backslashes.
 */
class MenuItemRequest extends CmsRequest
{
    private const HREF = '/^(\/(?!\/)[^\s"<>\\\\]*|https:\/\/[^\s"<>\\\\\/][^\s"<>\\\\]*)$/';

    protected array $texts = ['label', 'href'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'menu' => [$this->needed(), Rule::enum(MenuName::class)],
            'parent_id' => ['sometimes', 'nullable', 'uuid'],
            'label' => [$this->needed(), 'string', 'max:60', self::ONE_LINE],
            'href' => [$this->needed(), 'string', 'max:300', self::ONE_LINE, 'regex:'.self::HREF],
            'sort_order' => ['sometimes', 'integer', 'between:-9999,9999'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['menu' => 'menu', 'parent_id' => 'bovenliggend item', 'label' => 'tekst', 'href' => 'adres', 'sort_order' => 'volgorde'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'href.regex' => 'Gebruik een adres op deze site (begint met /) of https://.',
            'menu.enum' => 'Kies een menu.',
            'parent_id.uuid' => 'Kies een bovenliggend item uit de lijst.',
        ];
    }
}
