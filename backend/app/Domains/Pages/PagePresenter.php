<?php

namespace App\Domains\Pages;

use App\Domains\Identity\UserDirectory;
use App\Domains\Media\MediaCatalog;
use App\Domains\Pages\Blocks\BlockValidator;
use App\Domains\Pages\Blocks\StoredBlocks;

/**
 * The JSON shape of a page for the CRM: the editable state, whether a concept is open, the versions and small tiles of
 * every photo the state uses (so the editor can show them without extra calls).
 */
final class PagePresenter
{
    /** Versions shown in the side column. */
    private const REVISIONS = 20;

    public function __construct(private readonly MediaCatalog $media, private readonly UserDirectory $users) {}

    /**
     * @return array<string, mixed>
     */
    public static function summary(Page $page): array
    {
        return [
            'id' => $page->id,
            'path' => $page->path,
            'title' => PageState::editable($page)['title'],
            'published' => $page->published,
            'has_draft' => $page->draft !== null,
            'updated_at' => $page->updated_at->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Page $page): array
    {
        $state = PageState::editable($page);
        $blocks = $state['blocks'];
        $photoIds = BlockValidator::mediaIds($blocks);
        if ($state['image_media_id'] !== null) {
            $photoIds[] = $state['image_media_id'];
        }
        // The imported state (version 0) always stays in the list, however often the content was published since.
        $revisions = PageRevision::query()->where('page_id', $page->id)
            ->orderByRaw('version = 0 DESC')->orderByDesc('version')->limit(self::REVISIONS)
            ->get(['id', 'version', 'note', 'published_by', 'published_at'])->sortByDesc('version')->values();
        $names = $this->users->namesFor($revisions->map(fn (PageRevision $revision): ?string => $revision->published_by));

        return self::summary($page) + [
            'homepage' => $page->isHomepage(),
            'slug' => PagePath::slugOf($page->path),
            'parent_path' => PagePath::parentOf($page->path),
            'can_go_online' => $page->hasPublication(),
            'draft_version' => $page->draft_version,
            'state' => ['blocks' => StoredBlocks::present($state['blocks'])] + $state,
            'photos' => (object) $this->media->tiles(array_values(array_unique($photoIds))),
            'revisions' => $revisions->map(fn (PageRevision $revision): array => [
                'id' => $revision->id,
                'version' => $revision->version,
                'note' => $revision->note,
                'published_by' => $names[$revision->published_by ?? ''] ?? null,
                'published_at' => $revision->published_at->toIso8601String(),
            ])->all(),
        ];
    }
}
