<?php

namespace App\Domains\Blog;

use App\Domains\Identity\UserDirectory;
use App\Domains\Media\MediaCatalog;
use App\Domains\Pages\Blocks\BlockValidator;
use App\Domains\Pages\Blocks\StoredBlocks;
use Illuminate\Support\Facades\DB;

/**
 * The JSON shape of a blog post for the CRM: the editable state, status, categories and tags, versions and small
 * tiles of every photo the state uses. `term_choices` lists every category and tag (a few dozen), so the screen can
 * offer them without a call to the categories screen.
 */
final class PostPresenter
{
    /** Versions shown in the side column. */
    private const REVISIONS = 20;

    public function __construct(private readonly MediaCatalog $media, private readonly UserDirectory $users) {}

    /**
     * @return array<string, mixed>
     */
    public static function summary(Post $post): array
    {
        return [
            'id' => $post->id,
            'slug' => $post->slug,
            'title' => is_array($post->draft) && is_string($post->draft['title'] ?? null) ? $post->draft['title'] : $post->title,
            'published' => $post->published,
            'scheduled' => $post->isScheduled(),
            'featured' => $post->featured,
            'has_draft' => $post->draft !== null,
            'post_date' => $post->published_at?->toIso8601String(),
            'updated_at' => $post->updated_at->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Post $post): array
    {
        $state = PostState::editable($post);
        $photoIds = BlockValidator::mediaIds($state['blocks']);
        if ($state['image_media_id'] !== null) {
            $photoIds[] = $state['image_media_id'];
        }
        // The imported state (version 0) always stays in the list, however often the content was published since.
        $revisions = PostRevision::query()->where('post_id', $post->id)
            ->orderByRaw('version = 0 DESC')->orderByDesc('version')->limit(self::REVISIONS)
            ->get(['id', 'version', 'note', 'published_by', 'published_at'])->sortByDesc('version')->values();
        $names = $this->users->namesFor($revisions->map(fn (PostRevision $revision): ?string => $revision->published_by));

        return self::summary($post) + [
            'can_go_online' => $post->hasPublication(),
            'draft_version' => $post->draft_version,
            'term_ids' => PostEditor::termIds($post->id),
            'state' => ['blocks' => StoredBlocks::present($state['blocks'])] + $state,
            'photos' => (object) $this->media->tiles(array_values(array_unique($photoIds))),
            'revisions' => $revisions->map(fn (PostRevision $revision): array => [
                'id' => $revision->id,
                'version' => $revision->version,
                'note' => $revision->note,
                'published_by' => $names[$revision->published_by ?? ''] ?? null,
                'published_at' => $revision->published_at->toIso8601String(),
            ])->all(),
            'term_choices' => self::termChoices(),
        ];
    }

    /**
     * All blog categories and tags: categories first, each in the order of the site.
     *
     * @return list<array{id: string, kind: string, name: string}>
     */
    private static function termChoices(): array
    {
        $choices = [];
        foreach (DB::table('post_terms')->orderBy('kind')->orderBy('sort_order')->orderBy('name')->get(['id', 'kind', 'name']) as $term) {
            if (is_string($term->id ?? null) && is_string($term->kind ?? null) && is_string($term->name ?? null)) {
                $choices[] = ['id' => $term->id, 'kind' => $term->kind, 'name' => $term->name];
            }
        }

        return $choices;
    }
}
