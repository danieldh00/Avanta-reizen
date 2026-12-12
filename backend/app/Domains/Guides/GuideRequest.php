<?php

namespace App\Domains\Guides;

use App\Support\Html\HtmlSanitizer;
use App\Support\Html\RichText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Input of POST /api/reisleiders (first name, optional slug) and PATCH /api/reisleiders/{guide} (only the fields that
 * change). An empty slug is made from the first name.
 */
class GuideRequest extends FormRequest
{
    private const NO_CONTROL = 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u';

    private const NO_TAGS = 'not_regex:/[<>]/';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $text = fn (int $max): array => ['sometimes', 'nullable', 'string', 'max:'.$max, self::NO_CONTROL, self::NO_TAGS];
        $rules = [
            'name' => [$this->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:120', self::NO_CONTROL, self::NO_TAGS],
            'slug' => ['sometimes', 'nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
                Rule::unique('guides', 'slug')->ignore($this->current()?->id)],
        ];
        if ($this->isMethod('post')) {
            return $rules;
        }

        return $rules + [
            'surname' => $text(120),
            'city' => $text(120),
            'since' => ['sometimes', 'nullable', 'string', 'regex:/^(19|20)\d{2}$/'],
            'quote' => $text(400),
            'intro' => ['sometimes', 'nullable', 'string', 'max:1000', 'not_regex:/[\x{0000}-\x{0009}\x{000B}-\x{001F}\x{007F}]/u', self::NO_TAGS],
            'body_html' => RichText::field(50_000),
            'gallery_title' => $text(120),
            'gallery_subtitle' => $text(120),
            'published' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'between:-100000,100000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'voornaam', 'surname' => 'achternaam', 'slug' => 'adres', 'city' => 'woonplaats',
            'since' => 'reisleider sinds', 'quote' => 'citaat', 'intro' => 'inleiding', 'body_html' => 'tekst', 'gallery_title' => 'titel van de galerij',
            'gallery_subtitle' => 'ondertitel van de galerij', 'published' => 'online', 'sort_order' => 'volgorde'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => 'Gebruik alleen kleine letters, cijfers en streepjes (bijv. martijn).',
            'slug.unique' => 'Dit adres is al in gebruik.',
            'since.regex' => 'Vul een jaartal in (bijv. 2015).',
            '*.not_regex' => 'Gebruik geen < of > en geen onzichtbare tekens.',
        ];
    }

    /**
     * A slug made from the first name must be free and not empty (the unique rule only sees a slug that was sent).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->derivesSlug()) {
                return;
            }
            $currentId = $this->current()?->id;
            $slug = $this->derivedSlug();
            $taken = Guide::query()->where('slug', $slug)
                ->when($currentId !== null, fn ($query) => $query->whereKeyNot($currentId))
                ->exists();
            if ($slug === '') {
                $validator->errors()->add('slug', 'Vul een adres in; uit deze naam is er geen te maken.');
            } elseif ($taken) {
                $validator->errors()->add('slug', 'Dit adres is al in gebruik; vul een ander in.');
            }
        }];
    }

    /**
     * Whether the slug is made from the name: a new guide without a slug, or a change that empties the slug.
     */
    private function derivesSlug(): bool
    {
        return ! $this->filled('slug') && ($this->isMethod('post') || $this->exists('slug'));
    }

    private function derivedSlug(): string
    {
        $name = $this->filled('name') ? $this->string('name')->value() : ($this->current()->name ?? '');

        // The same limit as a typed address (80); a cut never ends in a hyphen.
        return rtrim(Str::limit(Str::slug($name), 80, ''), '-');
    }

    /**
     * The guide being changed, or null when a new one is made.
     */
    private function current(): ?Guide
    {
        $current = $this->route('guide');

        return $current instanceof Guide ? $current : null;
    }

    /**
     * The validated values as model attributes: texts trimmed, the formatted text cleaned, null as '', an empty slug
     * made from the name.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = $this->validated();
        foreach ($values as $key => $value) {
            if ($key === 'body_html') {
                $values[$key] = app(HtmlSanitizer::class)->clean(is_string($value) ? $value : null);
            } elseif (! in_array($key, ['published', 'sort_order'], true)) {
                $values[$key] = is_string($value) ? trim($value) : '';
            }
        }
        if ($this->derivesSlug()) {
            $values['slug'] = $this->derivedSlug();
        }

        return $values;
    }
}
