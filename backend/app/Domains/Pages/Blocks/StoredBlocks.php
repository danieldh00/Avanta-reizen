<?php

namespace App\Domains\Pages\Blocks;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The blocks as they are stored in pages, posts and their versions (JSON lists): their shape in an API answer, and
 * changes that reach every place a block can be.
 */
final class StoredBlocks
{
    /** Tables whose `blocks` (and `draft.blocks` with `draft_version`, where they have one) hold blocks. */
    private const TABLES = ['pages' => true, 'posts' => true, 'page_revisions' => false, 'post_revisions' => false];

    /**
     * The blocks for a JSON answer: `data` and `style` are always objects. PHP writes an empty array as `[]`, and a
     * block without fields (the search bar of the homepage) then no longer fits the contract of the screen.
     *
     * @param  list<array<mixed>>  $blocks
     * @return list<array<mixed>>
     */
    public static function present(array $blocks): array
    {
        return array_map(fn (array $block): array => [
            ...$block,
            'data' => (object) (is_array($block['data'] ?? null) ? $block['data'] : []),
            'style' => (object) (is_array($block['style'] ?? null) ? $block['style'] : []),
        ], $blocks);
    }

    /**
     * Points every FAQ block at the new name of its category (the block keeps the name, the site looks it up), in the
     * published state, the concepts and the versions. A changed concept counts as a change, so an editor who has it
     * open does not put the old name back. Runs inside the transaction of the rename.
     */
    public function renameFaqCategory(string $old, string $new): void
    {
        foreach (self::TABLES as $table => $hasDraft) {
            $columns = $hasDraft ? ['id', 'blocks', 'draft'] : ['id', 'blocks'];
            $rows = DB::table($table)
                ->where(fn (Builder $query) => $query->whereRaw("blocks @> '[{\"type\":\"faq\"}]'::jsonb")
                    ->when($hasDraft, fn (Builder $inner) => $inner->orWhereRaw("draft->'blocks' @> '[{\"type\":\"faq\"}]'::jsonb")))
                ->orderBy('id')->lockForUpdate()->get($columns);
            foreach ($rows as $row) {
                $changes = [];
                $blocks = self::renamed(self::decode($row->blocks ?? null), $old, $new);
                if ($blocks !== null) {
                    $changes['blocks'] = self::encode($blocks);
                }
                $draft = self::decode($row->draft ?? null);
                $draftBlocks = self::renamed(is_array($draft['blocks'] ?? null) ? $draft['blocks'] : [], $old, $new);
                if ($draftBlocks !== null) {
                    $changes['draft'] = self::encode(['blocks' => $draftBlocks] + $draft);
                }
                if ($changes !== []) {
                    DB::table($table)->where('id', $row->id)
                        ->update($changes + ($hasDraft ? ['draft_version' => DB::raw('draft_version + 1')] : []));
                }
            }
        }
    }

    /**
     * The blocks with the new name, or null when no block uses the old one.
     *
     * @param  array<mixed>  $blocks
     * @return array<mixed>|null
     */
    private static function renamed(array $blocks, string $old, string $new): ?array
    {
        $changed = false;
        foreach ($blocks as $index => $block) {
            $data = is_array($block) && ($block['type'] ?? null) === 'faq' && is_array($block['data'] ?? null) ? $block['data'] : [];
            $name = $data['categorie'] ?? null;
            // The site compares without case, so this does too.
            if (is_array($block) && is_string($name) && $name !== '' && mb_strtolower($name) === mb_strtolower($old)) {
                $blocks[$index] = ['data' => ['categorie' => $new] + $data] + $block;
                $changed = true;
            }
        }

        return $changed ? $blocks : null;
    }

    /**
     * @return array<mixed>
     */
    private static function decode(mixed $json): array
    {
        $value = is_string($json) ? json_decode($json, true) : null;

        return is_array($value) ? $value : [];
    }

    /**
     * @param  array<mixed>  $value
     */
    private static function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
