<?php

namespace App\Domains\Redirects;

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
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $needed = $this->isMethod('post') ? 'required' : 'sometimes';
        /** @var Redirect|null $current */
        $current = $this->route('redirect');

        return [
            'from_path' => [$needed, 'string', 'max:500', 'regex:#^/[^\s?\#]*$#',
                Rule::unique('redirects', 'from_path')->ignore($current?->id)],
            'to_url' => [$needed, 'string', 'max:1000', 'regex:#^(/[^\s]*|https://[^\s/]+[^\s]*)$#'],
            'status' => [$needed, 'integer', Rule::in([301, 302])],
            'note' => ['sometimes', 'nullable', 'string', 'max:200', 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u'],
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
            'to_url.regex' => 'Een nieuw adres is een pad dat met / begint of een https-adres.',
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
            if ($from === $to) {
                $validator->errors()->add('to_url', 'Het nieuwe adres is gelijk aan het oude.');

                return;
            }
            $loops = Redirect::query()
                ->when($current !== null, fn ($query) => $query->whereKeyNot($current->id ?? ''))
                ->where(fn ($query) => $query->where('from_path', $to)->orWhere('to_url', $from))->exists();
            if ($loops) {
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
