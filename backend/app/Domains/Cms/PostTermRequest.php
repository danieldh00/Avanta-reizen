<?php

namespace App\Domains\Cms;

use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Input of POST /api/blog/categorieen-en-tags and PATCH …/{term}. The kind is fixed once the term exists; an empty
 * slug is made from the name; a slug is unique per kind.
 */
class PostTermRequest extends CmsRequest
{
    protected array $texts = ['name', 'intro', 'slug'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => $this->current() === null ? ['required', Rule::enum(PostTermKind::class)] : ['prohibited'],
            'name' => [$this->needed(), 'string', 'max:100', self::ONE_LINE],
            'slug' => ['sometimes', 'nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'],
            'intro' => ['sometimes', 'nullable', 'string', 'max:1000', self::MULTI_LINE],
            'sort_order' => ['sometimes', 'integer', 'between:-999999,999999'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['kind' => 'soort', 'name' => 'naam', 'slug' => 'slug', 'intro' => 'inleiding', 'sort_order' => 'volgorde'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'slug.regex' => 'Gebruik alleen kleine letters, cijfers en streepjes.',
            'kind.prohibited' => 'De soort van een bestaande categorie of tag verandert niet.',
        ];
    }

    /**
     * The (made) slug must exist and be free within the kind.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->changesSlug()) {
                return;
            }
            $slug = $this->slug();
            $current = $this->current();
            $kind = $current !== null ? $current->kind->value : $this->string('kind')->value();
            $taken = PostTerm::query()->where('kind', $kind)->where('slug', $slug)
                ->when($current !== null, fn ($query) => $query->whereKeyNot($current->id ?? ''))->exists();
            if ($slug === '') {
                $validator->errors()->add('slug', 'Vul een slug in; uit deze naam is er geen te maken.');
            } elseif ($taken) {
                $validator->errors()->add('slug', 'Dit adres bestaat al.');
            }
        }];
    }

    /**
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = parent::values();
        if ($this->changesSlug()) {
            $values['slug'] = $this->slug();
        }

        return $values;
    }

    /** A new term always gets a slug; a change only when it sends one (an empty one is made from the name). */
    private function changesSlug(): bool
    {
        return $this->current() === null || $this->exists('slug');
    }

    /** The sent slug, or else one made from the sent (or current) name. */
    private function slug(): string
    {
        $sent = trim($this->string('slug')->value());
        if ($sent !== '') {
            return $sent;
        }
        $name = $this->filled('name') ? $this->string('name')->value() : ($this->current()->name ?? '');

        return trim(Str::limit(Str::slug($name), 80, ''), '-');
    }

    private function current(): ?PostTerm
    {
        $term = $this->route('term');

        return $term instanceof PostTerm ? $term : null;
    }
}
