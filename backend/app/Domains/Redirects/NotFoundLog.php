<?php

namespace App\Domains\Redirects;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes the 404 log. A known address is counted by one atomic UPDATE; only a new address takes a lock and is only added
 * while the log has room (NotFoundEntry::MAX, after stale rows are removed), so a scanner cannot grow the table.
 */
final class NotFoundLog
{
    private const REFERRER_MAX = 200;

    /**
     * Counts one visit to `$path` (a path starting with /; a query string is cut off). `$referrer` is the address of
     * the page the visitor came from: only its host is kept.
     */
    public function record(string $path, ?string $referrer): void
    {
        $path = Str::before(Str::before($path, '?'), '#');
        if (! str_starts_with($path, '/') || mb_strlen($path) > 500) {
            return;
        }
        $host = $this->host($referrer);
        // A known address is one atomic UPDATE without a lock, so a scanner asking for the same address does not queue.
        if ($this->count($path, $host) > 0) {
            return;
        }
        DB::transaction(function () use ($path, $host): void {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['not_found_log']);
            if ($this->count($path, $host) > 0 || ! $this->hasRoom()) {
                return;
            }
            $entry = new NotFoundEntry;
            $entry->path = $path;
            $entry->referrer_host = $host;
            $entry->first_seen_at = now();
            $entry->last_seen_at = now();
            $entry->save();
        });
    }

    /** Counts a visit to a known address; returns the number of rows changed (0 = new address). */
    private function count(string $path, string $host): int
    {
        return NotFoundEntry::query()->where('path', $path)->update([
            'hits' => DB::raw('hits + 1'), 'last_seen_at' => now(),
            'referrer_host' => $host === '' ? DB::raw('referrer_host') : $host,
        ]);
    }

    /** Whether a new address fits: below the cap, or after stale rows are removed. Runs under the lock. */
    private function hasRoom(): bool
    {
        if (NotFoundEntry::query()->count() < NotFoundEntry::MAX) {
            return true;
        }
        NotFoundEntry::query()->where('last_seen_at', '<', now()->subDays(NotFoundEntry::STALE_DAYS))->delete();

        return NotFoundEntry::query()->count() < NotFoundEntry::MAX;
    }

    private function host(?string $referrer): string
    {
        $host = is_string($referrer) ? parse_url($referrer, PHP_URL_HOST) : null;

        return is_string($host) ? mb_substr(mb_strtolower($host), 0, self::REFERRER_MAX) : '';
    }
}
