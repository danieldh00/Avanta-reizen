<?php

namespace App\Domains\Redirects;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The entry for other domains to record that content moved: the old path gets a 301 to the new one. Call it inside
 * the transaction that changes the address. Chains are shortened (a redirect to the old path now points to the new
 * one) and a redirect from the new path is removed, so a move back never makes a loop.
 */
final class RedirectRegistry
{
    /** Longest note on an automatic redirect. */
    private const NOTE_MAX = 200;

    /**
     * Records that `$fromPath` moved to `$toPath` (both site paths starting with /). Nothing happens when they are
     * the same.
     *
     * Content nobody can see (a concept, offline) never takes an address from content that is visible: when it was not
     * visible (`$wasVisible`) an existing redirect from its old address stays, and while it is not visible
     * (`$isVisible`) a redirect from its new address stays until it is published (see OwnsPublicPath).
     */
    public function recordMove(string $fromPath, string $toPath, string $note, ?string $actorId, bool $wasVisible = true, bool $isVisible = true): void
    {
        if (! str_starts_with($fromPath, '/') || ! str_starts_with($toPath, '/')) {
            throw new InvalidArgumentException('A move goes from one site path to another.');
        }
        if ($fromPath === $toPath) {
            return;
        }
        DB::transaction(function () use ($fromPath, $toPath, $note, $actorId, $wasVisible, $isVisible): void {
            // A redirect from the new address to the old one is this content moving back: always removed, or it loops.
            Redirect::query()->where('from_path', $toPath)->when(! $isVisible, fn ($query) => $query->where('to_url', $fromPath))->delete();
            Redirect::query()->where('to_url', $fromPath)->update(['to_url' => $toPath, 'updated_at' => now()]);
            $row = ['id' => (string) Str::uuid(), 'from_path' => $fromPath, 'to_url' => $toPath, 'status' => 301,
                'note' => mb_substr($note, 0, self::NOTE_MAX), 'hits' => 0, 'created_by' => $actorId,
                'created_at' => now(), 'updated_at' => now()];
            if ($wasVisible) {
                Redirect::query()->upsert([$row], ['from_path'], ['to_url', 'status', 'note', 'updated_at']);
            } else {
                Redirect::query()->insertOrIgnore([$row]);
            }
            ContentMoved::dispatch($fromPath, $toPath);
        });
    }

    /**
     * Removes the redirect from `$path`, because content now lives on that address itself (see OwnsPublicPath).
     */
    public function forgetPath(string $path): void
    {
        Redirect::query()->where('from_path', $path)->delete();
    }

    /**
     * Records that everything under the path prefix `$fromPrefix` moved to `$toPrefix`, one redirect per given path
     * (for a page with subpages that moves together).
     *
     * @param  array<string, bool>  $paths  paths that start with `$fromPrefix` => whether visitors can see that page
     */
    public function recordTreeMove(array $paths, string $fromPrefix, string $toPrefix, string $note, ?string $actorId): void
    {
        foreach ($paths as $path => $visible) {
            if (str_starts_with($path, $fromPrefix)) {
                $this->recordMove($path, $toPrefix.substr($path, strlen($fromPrefix)), $note, $actorId, $visible, $visible);
            }
        }
    }
}
