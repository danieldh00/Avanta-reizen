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
     */
    public function recordMove(string $fromPath, string $toPath, string $note, ?string $actorId): void
    {
        if (! str_starts_with($fromPath, '/') || ! str_starts_with($toPath, '/')) {
            throw new InvalidArgumentException('A move goes from one site path to another.');
        }
        if ($fromPath === $toPath) {
            return;
        }
        DB::transaction(function () use ($fromPath, $toPath, $note, $actorId): void {
            Redirect::query()->where('from_path', $toPath)->delete();
            Redirect::query()->where('to_url', $fromPath)->update(['to_url' => $toPath, 'updated_at' => now()]);
            Redirect::query()->upsert(
                [['id' => (string) Str::uuid(), 'from_path' => $fromPath, 'to_url' => $toPath, 'status' => 301,
                    'note' => mb_substr($note, 0, self::NOTE_MAX), 'hits' => 0, 'created_by' => $actorId,
                    'created_at' => now(), 'updated_at' => now()]],
                ['from_path'],
                ['to_url', 'status', 'note', 'updated_at'],
            );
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
     * @param  list<string>  $paths  paths that start with `$fromPrefix`
     */
    public function recordTreeMove(array $paths, string $fromPrefix, string $toPrefix, string $note, ?string $actorId): void
    {
        foreach ($paths as $path) {
            if (str_starts_with($path, $fromPrefix)) {
                $this->recordMove($path, $toPrefix.substr($path, strlen($fromPrefix)), $note, $actorId);
            }
        }
    }
}
