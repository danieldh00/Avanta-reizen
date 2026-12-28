<?php

namespace App\Domains\Pages;

use App\Domains\Audit\AuditLog;
use App\Domains\Media\MediaCatalog;
use App\Domains\Pages\Blocks\BlockValidator;
use App\Domains\Redirects\RedirectRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * All changes to a page, each in one transaction with the row locked: the concept (save, discard, restore a
 * version), publishing, the address, online/offline and deleting. Every change of the concept checks `draft_version`
 * against the version the editor loaded (409 when someone else changed it in between) and raises it. Every change is
 * audited (field names and versions, never content).
 */
final class PageEditor
{
    public function __construct(
        private readonly BlockValidator $blocks,
        private readonly MediaCatalog $media,
        private readonly AuditLog $audit,
        private readonly RedirectRegistry $redirects,
    ) {}

    /**
     * A new page, offline, with its title as the concept. `$parent` null = top level; `$homepage` makes the page `/`.
     */
    public function create(string $title, string $slug, ?Page $parent, bool $homepage, ?string $actorId): Page
    {
        return DB::transaction(function () use ($title, $slug, $parent, $homepage, $actorId): Page {
            $path = $homepage ? Page::HOME : PagePath::build($slug, $parent->path ?? Page::HOME);
            if (Page::query()->where('path', $path)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages([$homepage ? 'homepage' : 'slug' => $homepage
                    ? 'Er is al een homepage.' : 'Op dit adres staat al een pagina.']);
            }
            $page = new Page(['path' => $path, 'title' => $title]);
            $page->draft = ['title' => $title, 'blocks' => []];
            $page->updated_by = $actorId;
            $page->save();
            $this->audit->record('page.created', $actorId, $page, ['path' => $path]);

            return $page;
        });
    }

    /**
     * Replaces the concept with the given state (fields already checked by the request; blocks checked here).
     *
     * @param  array<string, mixed>  $state
     */
    public function saveDraft(Page $page, int $version, array $state, ?string $actorId): Page
    {
        return $this->change($page, $version, function (Page $locked) use ($state, $actorId): void {
            $state['blocks'] = $this->blocks->validate($state['blocks'] ?? null, $locked->isHomepage());
            $this->checkPhotos(PageState::fromArray($state));
            $locked->draft = PageState::fromArray($state);
            $this->audit->record('page.draft_saved', $actorId, $locked, ['draft_version' => $locked->draft_version + 1]);
        }, $actorId);
    }

    /**
     * Puts the editable state online as a new version; the concept closes.
     */
    public function publish(Page $page, int $version, string $note, ?string $actorId): Page
    {
        return $this->change($page, $version, function (Page $locked) use ($note, $actorId): void {
            $state = PageState::editable($locked);
            $state['blocks'] = $this->blocks->validate($state['blocks'], $locked->isHomepage());
            $this->checkPhotos($state);
            $this->keepImported($locked);
            $last = PageRevision::query()->where('page_id', $locked->id)->max('version');
            $next = (is_numeric($last) ? (int) $last : 0) + 1;
            PageRevision::query()->create(['page_id' => $locked->id, 'version' => $next, 'note' => $note,
                'published_by' => $actorId, 'published_at' => now()] + $state);
            $locked->forceFill(array_diff_key($state, ['blocks' => true]));
            $locked->blocks = $state['blocks'];
            $locked->draft = null;
            $locked->published = true;
            $locked->managed_in_crm = true;
            $this->audit->record('page.published', $actorId, $locked, ['version' => $next]);
        }, $actorId);
    }

    /**
     * Keeps the imported state as version 0 before the first publication replaces it, so it can come back.
     */
    private function keepImported(Page $page): void
    {
        if ($page->managed_in_crm || ! $page->hasPublication() || PageRevision::query()->where('page_id', $page->id)->exists()) {
            return;
        }
        PageRevision::query()->create(['page_id' => $page->id, 'version' => 0, 'note' => 'Zoals geïmporteerd van de oude site',
            'published_by' => null, 'published_at' => $page->updated_at] + PageState::published($page));
    }

    /**
     * Throws the concept away; the published state stays.
     */
    public function discardDraft(Page $page, int $version, ?string $actorId): Page
    {
        return $this->change($page, $version, function (Page $locked) use ($actorId): void {
            $locked->draft = null;
            $this->audit->record('page.draft_discarded', $actorId, $locked);
        }, $actorId);
    }

    /**
     * Makes a published version the concept again (to check and publish).
     */
    public function restore(Page $page, int $version, PageRevision $revision, ?string $actorId): Page
    {
        return $this->change($page, $version, function (Page $locked) use ($revision, $actorId): void {
            $locked->draft = PageState::fromArray($revision->only(PageState::FIELDS));
            $this->audit->record('page.revision_restored', $actorId, $locked, ['version' => $revision->version]);
        }, $actorId);
    }

    /**
     * Online or offline. Online only after a publication (or with content from the import).
     */
    public function setOnline(Page $page, bool $online, ?string $actorId): Page
    {
        return DB::transaction(function () use ($page, $online, $actorId): Page {
            $locked = Page::query()->lockForUpdate()->findOrFail($page->id);
            if ($online && ! $locked->hasPublication()) {
                throw ValidationException::withMessages(['published' => 'Publiceer de pagina eerst; daarna kan ze online.']);
            }
            if ($locked->published !== $online) {
                $locked->published = $online;
                $locked->updated_by = $actorId;
                $locked->save();
                $this->audit->record($online ? 'page.online' : 'page.offline', $actorId, $locked);
            }

            return $locked;
        });
    }

    /**
     * Gives the page (and the pages below it) a new address; every old address gets a 301.
     */
    public function move(Page $page, string $slug, ?Page $parent, ?string $actorId): Page
    {
        return DB::transaction(function () use ($page, $slug, $parent, $actorId): Page {
            $locked = Page::query()->lockForUpdate()->findOrFail($page->id);
            if ($locked->isHomepage()) {
                throw ValidationException::withMessages(['slug' => 'De homepage blijft op /.']);
            }
            $parentPath = $parent === null ? Page::HOME : Page::query()->whereKey($parent->id)->sharedLock()->value('path');
            if (! is_string($parentPath)) {
                throw ValidationException::withMessages(['parent_id' => 'Deze pagina bestaat niet meer.']);
            }
            if (str_starts_with($parentPath, $locked->path)) {
                throw ValidationException::withMessages(['parent_id' => 'Een pagina kan niet onder zichzelf staan.']);
            }
            $target = PagePath::build($slug, $parentPath);
            if ($target === $locked->path) {
                return $locked;
            }
            $oldPath = $locked->path;
            $tree = Page::query()->where('path', 'like', addcslashes($oldPath, '%_\\').'%')->lockForUpdate()->get();
            /** @var array<string, string> $oldPaths old path per page id */
            $oldPaths = $tree->mapWithKeys(fn (Page $row): array => [$row->id => $row->path])->all();
            $visible = $tree->mapWithKeys(fn (Page $row): array => [$row->path => $row->isOnPublicSite()])->all();
            $newPaths = array_map(fn (string $path): string => $target.substr($path, strlen($oldPath)), $oldPaths);
            if (max([0, ...array_map('strlen', array_values($newPaths))]) > PagePath::MAX) {
                throw ValidationException::withMessages(['slug' => 'Het adres wordt te lang.']);
            }
            if (Page::query()->whereIn('path', array_values($newPaths))->whereKeyNot(array_keys($oldPaths))->exists()) {
                throw ValidationException::withMessages(['slug' => 'Op dit adres staat al een pagina.']);
            }
            // Two steps, so the unique index never sees two pages on one path while the tree moves.
            DB::table('pages')->whereIn('id', array_keys($oldPaths))->update(['path' => DB::raw("'/verplaatsen-' || id || '/'")]);
            foreach ($newPaths as $id => $path) {
                DB::table('pages')->where('id', $id)->update(['path' => $path, 'updated_by' => $actorId, 'updated_at' => now()]);
            }
            $this->redirects->recordTreeMove($visible, $oldPath, $target, 'Pagina verplaatst', $actorId);
            $this->audit->record('page.moved', $actorId, $locked, ['from' => $oldPath, 'to' => $target]);

            return $locked->refresh();
        });
    }

    /**
     * Deletes a page without pages below it; the homepage cannot be deleted (put it offline instead).
     */
    public function delete(Page $page, ?string $actorId): void
    {
        DB::transaction(function () use ($page, $actorId): void {
            $locked = Page::query()->lockForUpdate()->findOrFail($page->id);
            if ($locked->isHomepage()) {
                throw ValidationException::withMessages(['page' => 'De homepage kan niet weg. Zet haar offline als de vaste homepage terug moet.']);
            }
            if (Page::query()->where('path', 'like', addcslashes($locked->path, '%_\\').'_%')->exists()) {
                throw ValidationException::withMessages(['page' => 'Onder deze pagina staan nog andere pagina\'s. Verplaats of verwijder die eerst.']);
            }
            $this->audit->record('page.deleted', $actorId, $locked, ['path' => $locked->path]);
            $locked->delete();
            // The old address (and every redirect that led to it) goes to the page above, never to a 404.
            $parent = PagePath::parentOf($locked->path);
            $parentVisible = Page::query()->where('path', $parent)->first(['id', 'published'])?->isOnPublicSite() ?? false;
            $this->redirects->recordMove($locked->path, $parent, 'Pagina verwijderd', $actorId, $locked->isOnPublicSite(), $parentVisible);
        });
    }

    /**
     * Runs a change of the concept on the locked row after the version check, then raises the version and saves.
     *
     * @param  callable(Page): void  $change
     */
    private function change(Page $page, int $version, callable $change, ?string $actorId): Page
    {
        return DB::transaction(function () use ($page, $version, $change, $actorId): Page {
            $locked = Page::query()->lockForUpdate()->findOrFail($page->id);
            if ($locked->draft_version !== $version) {
                abort(409, 'Deze pagina is intussen ergens anders gewijzigd. Laad haar opnieuw om de nieuwste stand te zien.');
            }
            $change($locked);
            $locked->draft_version += 1;
            $locked->updated_by = $actorId;
            $locked->save();

            return $locked;
        });
    }

    /**
     * Locks the photos of a state FOR SHARE and refuses a state with a photo that no longer exists or is not ready.
     *
     * @param  array{image_media_id: string|null, blocks: list<array<mixed>>}  $state
     */
    private function checkPhotos(array $state): void
    {
        if ($state['image_media_id'] !== null && ! $this->media->lockReady([$state['image_media_id']])) {
            throw ValidationException::withMessages(['image_media_id' => 'Deze foto bestaat niet (meer) of is nog niet klaar.']);
        }
        $blocks = $state['blocks'];
        BlockValidator::checkPhotos($blocks, $this->media->lockReadyIds(BlockValidator::mediaIds($blocks)));
    }
}
