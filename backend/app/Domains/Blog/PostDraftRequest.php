<?php

namespace App\Domains\Blog;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Input of PUT /api/blog/{post}/concept: the whole editable state plus the `draft_version` the editor loaded. The post
 * date comes as local time in Europe/Amsterdam (`2027-03-01T09:30`, empty = when publishing). The blocks are checked by
 * BlockValidator in PostEditor.
 */
class PostDraftRequest extends FormRequest
{
    private const TEXT = 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u';

    private const MULTILINE = 'not_regex:/[\x{0000}-\x{0009}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'draft_version' => ['required', 'integer', 'min:0'],
            'title' => ['required', 'string', 'max:200', self::TEXT],
            'intro' => ['nullable', 'string', 'max:2000', self::MULTILINE],
            'excerpt' => ['nullable', 'string', 'max:400', self::MULTILINE],
            'image_media_id' => ['nullable', 'uuid'],
            'seo_title' => ['nullable', 'string', 'max:70', self::TEXT],
            'seo_description' => ['nullable', 'string', 'max:300', self::TEXT],
            'post_date' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:2000-01-01', 'before:2100-01-01'],
            'blocks' => ['present', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['title' => 'titel', 'intro' => 'inleiding', 'excerpt' => 'samenvatting', 'image_media_id' => 'uitgelichte afbeelding',
            'seo_title' => 'titel voor zoekmachines', 'seo_description' => 'omschrijving voor zoekmachines', 'post_date' => 'publicatiedatum',
            'blocks' => 'blokken'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['*.not_regex' => 'Gebruik geen onzichtbare tekens.', 'post_date.*' => 'Vul een geldige datum en tijd in.'];
    }

    /**
     * The state as sent: texts trimmed, null as '', the post date as an ISO moment.
     *
     * @return array<string, mixed>
     */
    public function state(): array
    {
        $text = fn (string $key): string => trim(str_replace("\r\n", "\n", $this->string($key)->value()));
        $date = $this->filled('post_date')
            ? Carbon::createFromFormat('Y-m-d\TH:i', $this->string('post_date')->value(), 'Europe/Amsterdam')?->toIso8601String()
            : null;

        return ['title' => $text('title'), 'intro' => $text('intro'), 'excerpt' => $text('excerpt'),
            'image_media_id' => $this->filled('image_media_id') ? $this->string('image_media_id')->lower()->value() : null,
            'seo_title' => $text('seo_title'), 'seo_description' => $text('seo_description'), 'post_date' => $date,
            'blocks' => $this->input('blocks')];
    }
}
