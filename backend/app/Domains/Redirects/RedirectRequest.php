<?php

namespace App\Domains\Redirects;

use App\Domains\Seo\SeoSettings;
use App\Domains\Settings\SettingsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Input of POST /api/doorverwijzingen and PATCH /api/doorverwijzingen/{redirect}: an old path (starting with /, no
 * spaces, no query string), a target (a site path or an https address), 301 or 302 and a note. A redirect that would
 * point to itself or form a loop with another one is refused.
 */
class RedirectRequest extends FormRequest
{
    /** No control characters (line breaks and NUL included). */
    private const NO_CONTROL = 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u';

    /**
     * Brings both addresses to the one spelling the site asks for (SitePath) and turns a target on the site's own
     * domain into a path, so the checks below compare the same thing. What cannot be a path is left for the rules.
     */
    protected function prepareForValidation(): void
    {
        $from = $this->input('from_path');
        if (is_string($from) && strpbrk($from, '?#') === false) {
            $this->merge(['from_path' => SitePath::normalize($from) ?? $from]);
        }
        $to = $this->input('to_url');
        if (is_string($to)) {
            $this->merge(['to_url' => $this->target($to)]);
        }
    }

    private function target(string $to): string
    {
        $parts = str_starts_with($to, 'https://') ? parse_url($to) : false;
        if (is_array($parts) && ! isset($parts['user']) && ! isset($parts['port']) && $this->isOwnHost($parts['host'] ?? '')) {
            $to = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '').(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
        }
        $path = SitePath::normalize($to);

        return $path === null ? $to : $path.substr($to, strcspn($to, '?#'));
    }

    /** Whether this host is the public site itself, with or without `www.`. */
    private function isOwnHost(string $host): bool
    {
        $bare = static fn (string $name): string => (string) preg_replace('/^www\./', '', strtolower($name));
        $siteUrl = app(SettingsService::class)->get(SeoSettings::SITE_URL);
        $siteHost = is_string($siteUrl) ? parse_url($siteUrl, PHP_URL_HOST) : null;

        return is_string($siteHost) && $bare($host) === $bare($siteHost);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $needed = $this->isMethod('post') ? 'required' : 'sometimes';
        /** @var Redirect|null $current */
        $current = $this->route('redirect');

        return [
            'from_path' => [$needed, 'string', 'max:'.SitePath::MAX_LENGTH, 'regex:#^/[^\s?\#]*\z#', self::NO_CONTROL,
                Rule::unique('redirects', 'from_path')->ignore($current?->id)],
            'to_url' => [$needed, 'string', 'max:1000', 'regex:'.Redirect::TARGET_PATTERN, self::NO_CONTROL],
            'status' => [$needed, 'integer', Rule::in([301, 302])],
            'note' => ['sometimes', 'nullable', 'string', 'max:200', self::NO_CONTROL],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['from_path' => 'oud adres', 'to_url' => 'nieuw adres', 'status' => 'soort', 'note' => 'notitie'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'from_path.regex' => 'Een oud adres begint met / en bevat geen spaties, ? of #.',
            'from_path.unique' => 'Dit adres verwijst al door.',
            'to_url.regex' => 'Een nieuw adres is een pad dat met één / begint (niet // of /\\) of een https-adres.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            /** @var Redirect|null $current */
            $current = $this->route('redirect');
            $from = $this->string('from_path', $current->from_path ?? '')->value();
            $to = $this->string('to_url', $current->to_url ?? '')->value();
            if ($this->has('from_path') && SitePath::isOwnAddress($from)) {
                $validator->errors()->add('from_path', 'De homepage en adressen onder /app/ en /api/ kunnen niet worden doorverwezen.');

                return;
            }
            if (array_intersect(SitePath::variants($from), SitePath::variants($to)) !== []) {
                $validator->errors()->add('to_url', 'Het nieuwe adres is gelijk aan het oude.');

                return;
            }
            // Checked again under the lock when saving (RedirectsController), where two requests cannot overtake each other.
            if (Redirect::wouldLoop($from, $to, $current?->id)) {
                $validator->errors()->add('to_url', 'Dit zou een lus met een andere doorverwijzing maken. Pas die eerst aan.');
            }
        }];
    }

    /**
     * The validated values as attributes (a missing note becomes '').
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = $this->validated();
        if (array_key_exists('note', $values)) {
            $values['note'] = is_string($values['note']) ? trim($values['note']) : '';
        }

        return $values;
    }
}
