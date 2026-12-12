<?php

namespace App\Domains\Cms;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Base of the CMS form requests: a new record needs its required fields, a change sends only what changes; texts
 * are trimmed and null becomes ''.
 */
abstract class CmsRequest extends FormRequest
{
    /** No control characters (line breaks included) in a one-line text. */
    protected const ONE_LINE = 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u';

    /** Line breaks allowed, other control characters not (PostgreSQL refuses NUL in text). */
    protected const MULTI_LINE = 'not_regex:/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u';

    /** @var list<string> */
    protected array $texts = [];

    /** 'required' for a new record (POST), else 'sometimes'. */
    protected function needed(): string
    {
        return $this->isMethod('post') ? 'required' : 'sometimes';
    }

    /**
     * The validated values as model attributes.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = $this->validated();
        foreach ($this->texts as $text) {
            if (array_key_exists($text, $values)) {
                $values[$text] = is_string($values[$text]) ? trim($values[$text]) : '';
            }
        }

        return $values;
    }
}
