<?php

namespace App\Domains\Blog;

use App\Domains\Audit\AuditLog;
use App\Domains\Media\MediaCatalog;
use App\Domains\Pages\Blocks\BlockValidator;
use App\Domains\Pages\PagePath;
use App\Domains\Redirects\RedirectRegistry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * All changes to a blog post, each in one transaction with the row locked: the concept (save, discard, restore a
 * version), publishing or scheduling, the address, categories and tags, featured, online/offline and deleting. A change
 * of the concept checks `draft_version` (409 when someone else changed it) and raises it. Every change is audited
 * (field names and versions, never content).
 */
final class PostEditor
{
    public function __construct(
        private readonly BlockValidator $blocks,
        private readonly MediaCatalog $media,
        private readonly AuditLog $audit,
        private readonly RedirectRegistry $redirects,
    ) {}

    /**
     * A new post, offline, with its title as the concept.
     */
    public function create(string $title, string $slug, ?string $actorId): Post
    {
        return DB::transaction(function () use ($title, $slug, $actorId): Post {
            $this->checkSlug($slug, null);
            $post = new Post(['slug' => $slug, 'title' => $title]);
            $post->draft = ['title' => $title, 'blocks' => []];
            $post->updated_by = $actorId;
            $this->saveUnique($post);
            $this->audit->record('post.created', $actorId, $post, ['slug' => $slug]);

            return $post;
        });
    }

    /**
     * Replaces the concept with the given state (fields checked by the request; blocks checked here).
     *
     * @param  array<string, mixed>  $state
     */
    public function saveDraft(Post $post, int $version, array $state, ?string $actorId): Post
    {
        return $this->change($post, $version, function (Post $locked) use ($state, $actorId): void {
            $state['blocks'] = $this->blocks->validate($state['blocks'] ?? null, false);
            $normalised = PostState::fromArray($state);
            $this->checkPhotos($normalised);
            $locked->draft = $normalised;
            $this->audit->record('post.draft_saved', $actorId, $locked, ['draft_version' => $locked->draft_version + 1]);
        }, $actorId);
    }

    /**
     * Puts the editable state online as a new version; with a post date in the future the post is scheduled.
     */
    public function publish(Post $post, int $version, string $note, ?string $actorId): Post
    {
        return $this->change($post, $version, function (Post $locked) use ($note, $actorId): void {
            $state = PostState::editable($locked);
            $state['blocks'] = $this->blocks->validate($state['blocks'], false);
            $this->checkPhotos($state);
            // utc(): the timestamptz column is written without offset, in the app's time zone (UTC).
            // Without a date the moment of an earlier publication stays; a moment still to come was a schedule, and an
            // empty date ends that: the post goes online now.
            $earlier = $locked->published_at?->isPast() === true ? $locked->published_at : now();
            $postDate = $state['post_date'] !== null ? Carbon::parse($state['post_date'])->utc() : $earlier;
            $this->keepImported($locked);
            $last = PostRevision::query()->where('post_id', $locked->id)->max('version');
            $next = (is_numeric($last) ? (int) $last : 0) + 1;
            PostRevision::query()->create(['post_id' => $locked->id, 'version' => $next, 'note' => $note, 'published_by' => $actorId,
                'published_at' => now(), 'post_date' => $postDate] + array_diff_key($state, ['post_date' => true]));
            $locked->forceFill(array_diff_key($state, ['blocks' => true, 'post_date' => true]));
            $locked->blocks = $state['blocks'];
            $locked->published_at = $postDate;
            $locked->draft = null;
            $locked->published = true;
            $locked->managed_in_crm = true;
            $this->audit->record('post.published', $actorId, $locked, ['version' => $next, 'scheduled' => $postDate->isFuture()]);
        }, $actorId);
    }

    /**
     * Keeps the imported state as version 0 before the first publication replaces it, so it can come back.
     */
    private function keepImported(Post $post): void
    {
        if ($post->managed_in_crm || ! $post->hasPublication() || PostRevision::query()->where('post_id', $post->id)->exists()) {
            return;
        }
        PostRevision::query()->create(['post_id' => $post->id, 'version' => 0, 'note' => 'Zoals geïmporteerd van de oude site',
            'published_by' => null, 'published_at' => $post->updated_at, 'post_date' => $post->published_at]
            + array_diff_key(PostState::published($post), ['post_date' => true]));
    }

    /**
     * Throws the concept away; the published state stays.
     */
    public function discardDraft(Post $post, int $version, ?string $actorId): Post
    {
        return $this->change($post, $version, function (Post $locked) use ($actorId): void {
            $locked->draft = null;
            $this->audit->record('post.draft_discarded', $actorId, $locked);
        }, $actorId);
    }

    /**
     * Makes a published version the concept again.
     */
    public function restore(Post $post, int $version, PostRevision $revision, ?string $actorId): Post
    {
        return $this->change($post, $version, function (Post $locked) use ($revision, $actorId): void {
            $stored = $revision->only(PostState::FIELDS);
            $stored['post_date'] = $revision->post_date?->toIso8601String();
            $locked->draft = PostState::fromArray($stored);
            $this->audit->record('post.revision_restored', $actorId, $locked, ['version' => $revision->version]);
        }, $actorId);
    }

    /**
     * Online or offline (online only after a publication). An offline post is never featured.
     */
    public function setOnline(Post $post, bool $online, ?string $actorId): Post
    {
        return $this->locked($post, function (Post $locked) use ($online, $actorId): void {
            if ($online && ! $locked->hasPublication()) {
                throw ValidationException::withMessages(['published' => 'Publiceer het bericht eerst; daarna kan het online.']);
            }
            if ($locked->published !== $online) {
                $locked->published = $online;
                $locked->featured = $online && $locked->featured;
                $this->audit->record($online ? 'post.online' : 'post.offline', $actorId, $locked);
            }
        }, $actorId);
    }

    /**
     * A new address; the old one gets a 301.
     */
    public function changeSlug(Post $post, string $slug, ?string $actorId): Post
    {
        return $this->locked($post, function (Post $locked) use ($slug, $actorId): void {
            if ($slug === $locked->slug) {
                return;
            }
            $this->checkSlug($slug, $locked->id);
            $old = $locked->slug;
            $locked->slug = $slug;
            $this->saveUnique($locked);
            $this->redirects->recordMove(Post::publicPath($old), Post::publicPath($slug), 'Blogbericht kreeg een ander adres', $actorId, $locked->isOnPublicSite(), $locked->isOnPublicSite());
            $this->audit->record('post.moved', $actorId, $locked, ['from' => $old, 'to' => $slug]);
        }, $actorId);
    }

    /**
     * The categories and tags (all of them, replaced) and whether the post is featured (at most one post is; choosing
     * this one ends the other).
     *
     * @param  list<string>|null  $termIds  null = leave as they are
     */
    public function setDetails(Post $post, ?array $termIds, ?bool $featured, ?string $actorId): Post
    {
        return DB::transaction(fn (): Post => $this->changeDetails($post, $termIds, $featured, $actorId));
    }

    /**
     * Choosing a featured post takes one transaction lock first, before the row lock: two editors featuring two
     * different posts at the same time then run one after the other (the second sees the first as featured and ends
     * it), instead of both missing each other and the second failing on the unique index `posts_one_featured`.
     * Taking it before the row lock keeps the lock order the same in every transaction, so there is no deadlock.
     *
     * @param  list<string>|null  $termIds
     */
    private function changeDetails(Post $post, ?array $termIds, ?bool $featured, ?string $actorId): Post
    {
        if ($featured === true) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['posts:featured']);
        }

        return $this->locked($post, function (Post $locked) use ($termIds, $featured, $actorId): void {
            $changed = [];
            if ($termIds !== null && $this->replaceTerms($locked, $termIds)) {
                $changed[] = 'terms';
            }
            if ($featured !== null && $featured !== $locked->featured) {
                if ($featured && ! $locked->published) {
                    throw ValidationException::withMessages(['featured' => 'Alleen een bericht dat online staat kan uitgelicht worden.']);
                }
                if ($featured) {
                    Post::query()->where('featured', true)->whereKeyNot($locked->id)->update(['featured' => false]);
                }
                $locked->featured = $featured;
                $changed[] = 'featured';
            }
            if ($changed !== []) {
                $locked->touch();
                $this->audit->record('post.details_changed', $actorId, $locked, ['fields' => implode(',', $changed)]);
            }
        }, $actorId);
    }

    public function delete(Post $post, ?string $actorId): void
    {
        DB::transaction(function () use ($post, $actorId): void {
            $locked = Post::query()->lockForUpdate()->findOrFail($post->id);
            $this->audit->record('post.deleted', $actorId, $locked, ['slug' => $locked->slug]);
            $locked->delete();
            // The old address (and every redirect that led to it) goes to the blog overview, never to a 404.
            $this->redirects->recordMove(Post::publicPath($locked->slug), Post::OVERVIEW, 'Blogbericht verwijderd', $actorId, $locked->isOnPublicSite());
        });
    }

    /**
     * The ids of the categories and tags of a post.
     *
     * @return list<string>
     */
    public static function termIds(string $postId): array
    {
        return array_values(array_filter(DB::table('post_term_links')->where('post_id', $postId)->pluck('post_term_id')->all(), 'is_string'));
    }

    /**
     * @param  list<string>  $termIds
     */
    private function replaceTerms(Post $post, array $termIds): bool
    {
        $termIds = array_values(array_unique($termIds));
        // FOR SHARE: a term cannot be deleted between this check and the link.
        $found = DB::table('post_terms')->whereIn('id', $termIds)->sharedLock()->pluck('id')->all();
        if (count($found) !== count($termIds)) {
            throw ValidationException::withMessages(['term_ids' => 'Kies alleen categorieën en tags uit de lijst.']);
        }
        $current = self::termIds($post->id);
        sort($current);
        $sorted = $termIds;
        sort($sorted);
        if ($current === $sorted) {
            return false;
        }
        DB::table('post_term_links')->where('post_id', $post->id)->delete();
        DB::table('post_term_links')->insert(array_map(fn (string $id): array => ['post_id' => $post->id, 'post_term_id' => $id], $termIds));

        return true;
    }

    /**
     * The address of a post must be free: not reserved by the site, not a top-level page, not another post.
     */
    private function checkSlug(string $slug, ?string $ignoreId): void
    {
        if (preg_match(PagePath::SLUG_PATTERN, $slug) !== 1 || strlen($slug) > 80) {
            throw ValidationException::withMessages(['slug' => 'Gebruik alleen kleine letters, cijfers en streepjes.']);
        }
        if (PagePath::isReserved($slug)) {
            throw ValidationException::withMessages(['slug' => 'Dit adres gebruikt de site zelf. Kies een ander.']);
        }
        if (DB::table('pages')->where('path', Post::publicPath($slug))->exists()) {
            throw ValidationException::withMessages(['slug' => 'Op dit adres staat een pagina. Kies een ander.']);
        }
        if (Post::query()->where('slug', $slug)->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))->exists()) {
            throw ValidationException::withMessages(['slug' => 'Dit adres is al in gebruik.']);
        }
    }

    private function saveUnique(Post $post): void
    {
        try {
            $post->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => 'Dit adres is al in gebruik.']);
        }
    }

    /**
     * Runs a change of the concept on the locked row after the version check, then raises the version and saves.
     *
     * @param  callable(Post): void  $change
     */
    private function change(Post $post, int $version, callable $change, ?string $actorId): Post
    {
        return $this->locked($post, function (Post $locked) use ($version, $change): void {
            if ($locked->draft_version !== $version) {
                abort(409, 'Dit bericht is intussen ergens anders gewijzigd. Laad het opnieuw om de nieuwste stand te zien.');
            }
            $change($locked);
            $locked->draft_version += 1;
        }, $actorId);
    }

    /**
     * Runs a change on the locked row and saves it when something changed.
     *
     * @param  callable(Post): void  $change
     */
    private function locked(Post $post, callable $change, ?string $actorId): Post
    {
        return DB::transaction(function () use ($post, $change, $actorId): Post {
            $locked = Post::query()->lockForUpdate()->findOrFail($post->id);
            $change($locked);
            if ($locked->isDirty()) {
                $locked->updated_by = $actorId;
                $locked->save();
            }

            return $locked;
        });
    }

    /**
     * @param  array{image_media_id: string|null, blocks: list<array<mixed>>}  $state
     */
    private function checkPhotos(array $state): void
    {
        if ($state['image_media_id'] !== null && ! $this->media->lockReady([$state['image_media_id']])) {
            throw ValidationException::withMessages(['image_media_id' => 'Deze foto bestaat niet (meer) of is nog niet klaar.']);
        }
        BlockValidator::checkPhotos($state['blocks'], $this->media->lockReadyIds(BlockValidator::mediaIds($state['blocks'])));
    }
}
