<?php

namespace App\Domains\Trips;

use App\Support\Html\HtmlSanitizer;
use App\Support\Html\RichText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Input of POST /api/reizen and PATCH /api/reizen/{trip}. A new trip needs a title and a departure date; a change
 * sends only the fields that change. An empty slug is made from the title. Money is in whole cents. `category_ids`
 * replaces the categories of the trip. A trip has at most one guide and may be online before that guide is known ("reisleider volgt").
 */
class TripRequest extends FormRequest
{
    private const TEXT = ['not_regex:/[\x{0000}-\x{001F}\x{007F}<>]/u'];

    /** A date of a trip: a typo such as the year 0027 is refused (and PostgreSQL knows no year 0). */
    public const DATE = ['date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'];

    public const DATE_MESSAGE = 'Vul een geldige vertrekdatum in, met een jaartal van vier cijfers.';

    private const OFFER_MESSAGE = 'Vul een geldige datum in met een jaartal van vier cijfers, of laat het leeg.';

    private const MAX_CENTS = 100_000_000;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $text = fn (int $max): array => ['sometimes', 'nullable', 'string', 'max:'.$max, ...self::TEXT];
        $cents = ['sometimes', 'nullable', 'integer', 'between:0,'.self::MAX_CENTS];

        return [
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:200', ...self::TEXT],
            'slug' => ['sometimes', 'nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
                Rule::unique('trips', 'slug')->ignore($this->current()?->id)],
            'trip_code' => $text(30),
            'tagline' => $text(300),
            'summary' => ['sometimes', 'nullable', 'string', 'max:1000', 'not_regex:/[\x{0000}-\x{0009}\x{000B}-\x{001F}\x{007F}<>]/u'],
            'body_html' => RichText::field(200_000),
            'departure_date' => [$creating ? 'required' : 'sometimes', ...self::DATE],
            'offer_until' => ['sometimes', 'nullable', ...self::DATE],
            'duration_label' => $text(60),
            'duration_days' => ['sometimes', 'nullable', 'integer', 'between:1,366'],
            'price_cents' => $cents,
            'old_price_cents' => $cents,
            'extra_costs_cents' => $cents,
            'deposit_cents' => $cents,
            'price_note' => $text(500),
            'status_label' => $text(100),
            'capacity' => ['sometimes', 'nullable', 'integer', 'between:0,10000'],
            'guaranteed' => ['sometimes', 'boolean'],
            'fully_booked' => ['sometimes', 'boolean'],
            'is_new' => ['sometimes', 'boolean'],
            'published' => ['sometimes', 'boolean'],
            'guide_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('guides', 'id')],
            'gallery_title' => $text(120),
            'gallery_subtitle' => $text(120),
            'category_ids' => ['sometimes', 'array', 'max:50'],
            'category_ids.*' => ['uuid', 'distinct', Rule::exists('trip_categories', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['title' => 'titel', 'slug' => 'adres', 'trip_code' => 'reiscode', 'tagline' => 'ondertitel',
            'summary' => 'samenvatting', 'body_html' => 'reistekst', 'departure_date' => 'vertrekdatum', 'offer_until' => 'aanbieding tot',
            'duration_label' => 'duur', 'duration_days' => 'aantal dagen', 'price_cents' => 'prijs',
            'old_price_cents' => 'oude prijs', 'extra_costs_cents' => 'extra kosten', 'deposit_cents' => 'aanbetaling',
            'price_note' => 'toelichting op de prijs', 'status_label' => 'statustekst', 'capacity' => 'plaatsen',
            'guide_id' => 'reisleider', 'category_ids' => 'categorieën', 'category_ids.*' => 'categorie',
            'gallery_title' => 'titel van de galerij', 'gallery_subtitle' => 'ondertitel van de galerij', 'published' => 'online'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => 'Gebruik alleen kleine letters, cijfers en streepjes.',
            'slug.unique' => 'Dit adres is al in gebruik.',
            'departure_date.date_format' => self::DATE_MESSAGE,
            'departure_date.after_or_equal' => self::DATE_MESSAGE,
            'departure_date.before' => self::DATE_MESSAGE,
            'offer_until.date_format' => self::OFFER_MESSAGE,
            'offer_until.after_or_equal' => self::OFFER_MESSAGE,
            'offer_until.before' => self::OFFER_MESSAGE,
            'guide_id.exists' => 'Deze reisleider bestaat niet (meer).',
            'category_ids.*.exists' => 'Kies alleen categorieën uit de lijst.',
            '*.not_regex' => 'Gebruik geen < of > en geen onzichtbare tekens.',
        ];
    }

    /**
     * The derived slug must be free and not empty.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $current = $this->current();
            if (! $this->derivesSlug()) {
                return;
            }
            $slug = $this->derivedSlug();
            $taken = Trip::query()->where('slug', $slug)
                ->when($current !== null, fn ($query) => $query->whereKeyNot($current?->id))
                ->exists();
            if ($slug === '') {
                $validator->errors()->add('slug', 'Vul een adres in; uit deze titel is er geen te maken.');
            } elseif ($taken) {
                $validator->errors()->add('slug', 'Dit adres is al in gebruik; vul een ander in.');
            }
        }];
    }

    private function derivesSlug(): bool
    {
        return ! $this->filled('slug') && ($this->isMethod('post') || $this->exists('slug'));
    }

    private function derivedSlug(): string
    {
        $title = $this->filled('title') ? $this->string('title')->value() : ($this->current()->title ?? '');

        return rtrim(Str::limit(Str::slug($title), 80, ''), '-');
    }

    private function current(): ?Trip
    {
        $current = $this->route('trip');

        return $current instanceof Trip ? $current : null;
    }

    /**
     * The validated trip fields as model attributes (without the categories): texts trimmed, the formatted text
     * cleaned, an empty optional text as '' (the trip code as null), an empty slug made from the title.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        /** @var array<string, mixed> $values */
        $values = $this->safe()->except('category_ids');
        $nullable = ['trip_code', 'offer_until', 'duration_days', 'price_cents', 'old_price_cents', 'extra_costs_cents',
            'deposit_cents', 'capacity', 'guide_id'];
        foreach ($values as $key => $value) {
            if ($key === 'body_html') {
                $values[$key] = app(HtmlSanitizer::class)->clean(is_string($value) ? $value : null);
            } elseif (is_string($value)) {
                $values[$key] = trim($value);
            }
            if ($values[$key] === null || $values[$key] === '') {
                $values[$key] = in_array($key, $nullable, true) ? null : '';
            }
        }
        if ($this->derivesSlug()) {
            $values['slug'] = $this->derivedSlug();
        }

        return $values;
    }

    /**
     * The validated category ids, or null when the field was not sent.
     *
     * @return list<string>|null
     */
    public function categoryIds(): ?array
    {
        if (! $this->exists('category_ids')) {
            return null;
        }
        $ids = $this->validated('category_ids', []);

        return is_array($ids) ? array_values(array_filter($ids, is_string(...))) : [];
    }
}
