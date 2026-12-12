<?php

namespace App\Domains\Pages;

use App\Domains\Pages\Blocks\BlockCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * GET /api/blokken: the block types and style options for the block editor of pages and blog. Choices are lists of
 * {value, label}, so their order survives JSON (keys like "6" would otherwise be sorted). `sources` holds the choices
 * of the "source" fields (travel types and countries by slug, FAQ categories by name) as they are now; a block keeps its
 * value when the list changes later.
 *
 * @phpstan-import-type Field from BlockCatalog
 * @phpstan-import-type SubField from BlockCatalog
 */
class BlockCatalogController
{
    public function __invoke(): JsonResponse
    {
        $types = [];
        foreach (BlockCatalog::types() as $type => $definition) {
            $types[] = ['type' => $type, 'label' => $definition['label'], 'help' => $definition['help'],
                'home_only' => $definition['home_only'] ?? false, 'style' => BlockCatalog::defaultStyle($type),
                'fields' => array_map(self::field(...), $definition['fields'])];
        }
        $styles = [];
        foreach (BlockCatalog::STYLES as $name => $option) {
            $styles[] = ['name' => $name, 'label' => $option['label'], 'choices' => self::choices($option['choices'])];
        }

        return response()->json(['types' => $types, 'styles' => $styles,
            'limits' => ['blocks' => BlockCatalog::MAX_BLOCKS, 'trip_blocks' => BlockCatalog::MAX_TRIP_BLOCKS],
            'sources' => self::sources()]);
    }

    /**
     * The current choices of the "source" fields, read straight from their tables (only names and slugs).
     *
     * @return array<string, list<array{value: string, label: string}>>
     */
    private static function sources(): array
    {
        $categories = fn (string $kind): array => self::rows(DB::table('trip_categories')->where('kind', $kind)
            ->orderBy('sort_order')->orderBy('name')->get(['slug as value', 'name as label'])->all());

        return [
            'types' => $categories('type'),
            'countries' => $categories('bestemming'),
            'faq' => self::rows(DB::table('faq_categories')->orderBy('sort_order')->orderBy('name')->get(['name as value', 'name as label'])->all()),
        ];
    }

    /**
     * @param  array<mixed>  $rows
     * @return list<array{value: string, label: string}>
     */
    private static function rows(array $rows): array
    {
        $list = [];
        foreach ($rows as $row) {
            if (is_object($row) && isset($row->value, $row->label) && is_string($row->value) && is_string($row->label)) {
                $list[] = ['value' => $row->value, 'label' => $row->label];
            }
        }

        return $list;
    }

    /**
     * @param  Field|SubField  $field
     * @return array<string, mixed>
     */
    private static function field(array $field): array
    {
        $shown = ['name' => $field['name'], 'label' => $field['label'], 'kind' => $field['kind'],
            'required' => ($field['required'] ?? false) === true, 'max' => $field['max'] ?? null];
        if (isset($field['choices'])) {
            $shown['choices'] = self::choices($field['choices']);
        }
        if (isset($field['source'])) {
            $shown['source'] = $field['source'];
            $shown['empty'] = $field['empty'] ?? '';
        }
        if (isset($field['fields'])) {
            $shown['count'] = $field['count'] ?? 0;
            $shown['fields'] = array_map(self::field(...), $field['fields']);
        }

        return $shown;
    }

    /**
     * @param  array<int|string, string>  $choices
     * @return list<array{value: string, label: string}>
     */
    private static function choices(array $choices): array
    {
        $list = [];
        foreach ($choices as $value => $label) {
            $list[] = ['value' => (string) $value, 'label' => $label];
        }

        return $list;
    }
}
