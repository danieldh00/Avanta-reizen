<?php

namespace App\Domains\Trips;

use App\Support\Html\HtmlSanitizer;
use App\Support\Html\RichText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Input of POST /api/reistypes-en-landen and PATCH /api/reistypes-en-landen/{category}. A new category needs a name
 * and a kind; a change sends only the fields that change. An empty slug is made from the name.
 */
class CategoryRequest extends FormRequest
{
    private const NO_CONTROL = 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $ignore = $this->current()?->id;

        return [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:120', self::NO_CONTROL],
            'slug' => ['sometimes', 'nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
                Rule::unique('trip_categories', 'slug')->ignore($ignore)],
            'kind' => [$creating ? 'required' : 'sometimes', Rule::enum(CategoryKind::class)],
            'icon' => ['sometimes', 'nullable', Rule::in(CategoryIcon::CHOICES)],
            'intro' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'body_html' => RichText::field(100_000),
            'sort_order' => ['sometimes', 'integer', 'between:-9999,9999'],
            'show_on_home' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'naam', 'slug' => 'slug', 'kind' => 'soort', 'icon' => 'icoon', 'intro' => 'inleiding', 'body_html' => 'tekst',
            'sort_order' => 'volgorde', 'show_on_home' => 'tonen op de homepage'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => 'Gebruik alleen kleine letters, cijfers en streepjes.',
            'slug.unique' => 'Deze slug is al in gebruik.',
        ];
    }

    /**
     * A slug made from the name must be free as well (the unique rule only sees a slug that was sent).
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
            $taken = TripCategory::query()->where('slug', $slug)
                ->when($currentId !== null, fn ($query) => $query->whereKeyNot($currentId))
                ->exists();
            if ($slug === '') {
                $validator->errors()->add('slug', 'Vul een slug in; uit deze naam is er geen te maken.');
            } elseif ($taken) {
                $validator->errors()->add('slug', 'Deze slug is al in gebruik; vul een andere in.');
            }
        }];
    }

    /**
     * Whether the slug is made from the name: a new category without a slug, or a change that empties the slug.
     */
    private function derivesSlug(): bool
    {
        return ! $this->filled('slug') && ($this->isMethod('post') || $this->exists('slug'));
    }

    /**
     * The slug made from the sent name, or else from the current name.
     */
    private function derivedSlug(): string
    {
        $name = $this->filled('name') ? $this->string('name')->value() : ($this->current()->name ?? '');

        return rtrim(substr(Str::slug($name), 0, 80), '-');
    }

    /**
     * The category being changed, or null when a new one is made.
     */
    private function current(): ?TripCategory
    {
        $current = $this->route('category');

        return $current instanceof TripCategory ? $current : null;
    }

    /**
     * The validated values as model attributes: texts trimmed, the formatted text cleaned, null as '', an
     * empty slug made from the name.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = $this->validated();
        foreach (['name', 'intro', 'icon'] as $text) {
            if (array_key_exists($text, $values)) {
                $values[$text] = is_string($values[$text]) ? trim($values[$text]) : '';
            }
        }
        if (array_key_exists('body_html', $values)) {
            $values['body_html'] = app(HtmlSanitizer::class)->clean(is_string($values['body_html']) ? $values['body_html'] : null);
        }
        if ($this->derivesSlug()) {
            $values['slug'] = $this->derivedSlug();
        } elseif (array_key_exists('slug', $values)) {
            $values['slug'] = is_string($values['slug']) ? trim($values['slug']) : '';
        }

        return $values;
    }
}
