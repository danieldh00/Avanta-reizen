<?php

namespace App\Domains\Persons;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Body of POST /api/deelnemers/{person}/samenvoegen: the person it merges into (as shown on the screen) and the
 * choices per readable field and per block.
 */
class MergePersonsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'with' => ['required', 'uuid'],
            'fields' => ['present', 'array:'.implode(',', Person::PLAIN_FIELDS)],
            'fields.*' => ['in:keep,remove'],
            'blocks' => ['present', 'array:'.implode(',', array_map(fn (PersonBlock $block): string => $block->slug(), PersonBlock::cases()))],
            'blocks.*' => ['in:'.implode(',', PersonMerger::BLOCK_CHOICES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function fieldChoices(): array
    {
        return $this->choices('fields');
    }

    /**
     * @return array<string, string>
     */
    public function blockChoices(): array
    {
        return $this->choices('blocks');
    }

    /**
     * @return array<string, string>
     */
    private function choices(string $key): array
    {
        $choices = [];
        foreach ((array) $this->validated($key, []) as $name => $choice) {
            $choices[(string) $name] = is_string($choice) ? $choice : '';
        }

        return $choices;
    }
}
