<?php

namespace App\Domains\Pages;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input of PUT /api/paginas/{page}/concept: the whole editable state plus the `draft_version` the editor loaded. The
 * blocks are checked by BlockValidator in PageEditor (their rules depend on the page: homepage blocks only on `/`).
 */
class PageDraftRequest extends FormRequest
{
    private const TEXT = 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'draft_version' => ['required', 'integer', 'min:0'],
            'title' => ['required', 'string', 'max:200', self::TEXT],
            'pretitle' => ['nullable', 'string', 'max:200', self::TEXT],
            'intro' => ['nullable', 'string', 'max:2000', 'not_regex:/[\x{0000}-\x{0009}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u'],
            'image_media_id' => ['nullable', 'uuid'],
            'seo_title' => ['nullable', 'string', 'max:70', self::TEXT],
            'seo_description' => ['nullable', 'string', 'max:300', self::TEXT],
            'blocks' => ['present', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['title' => 'titel', 'pretitle' => 'bovenkop', 'intro' => 'inleiding', 'image_media_id' => 'kopfoto',
            'seo_title' => 'titel voor zoekmachines', 'seo_description' => 'omschrijving voor zoekmachines', 'blocks' => 'blokken'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['*.not_regex' => 'Gebruik geen onzichtbare tekens.'];
    }

    /**
     * The state as sent: texts trimmed, null as ''.
     *
     * @return array<string, mixed>
     */
    public function state(): array
    {
        $text = fn (string $key): string => trim(str_replace("\r\n", "\n", $this->string($key)->value()));

        return ['title' => $text('title'), 'pretitle' => $text('pretitle'), 'intro' => $text('intro'),
            'image_media_id' => $this->filled('image_media_id') ? $this->string('image_media_id')->lower()->value() : null,
            'seo_title' => $text('seo_title'), 'seo_description' => $text('seo_description'), 'blocks' => $this->input('blocks')];
    }
}
