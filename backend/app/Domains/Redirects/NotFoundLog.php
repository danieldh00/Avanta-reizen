<?php

namespace App\Domains\Redirects;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes the 404 log. One upsert counts a known address; a new address is only added while the log has room
 * (NotFoundEntry::MAX), after stale rows are removed, so a scanner cannot grow the table without limit.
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
        DB::transaction(function () use ($path, $host): void {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['not_found_log']);
            $known = NotFoundEntry::query()->where('path', $path)->update([
                'hits' => DB::raw('hits + 1'), 'last_seen_at' => now(),
                'referrer_host' => $host === '' ? DB::raw('referrer_host') : $host,
            ]);
            if ($known > 0) {
                return;
            }
            if (NotFoundEntry::query()->count() >= NotFoundEntry::MAX) {
                NotFoundEntry::query()->where('last_seen_at', '<', now()->subDays(NotFoundEntry::STALE_DAYS))->delete();
                if (NotFoundEntry::query()->count() >= NotFoundEntry::MAX) {
                    return;
                }
            }
            $entry = new NotFoundEntry;
            $entry->path = $path;
            $entry->referrer_host = $host;
            $entry->first_seen_at = now();
            $entry->last_seen_at = now();
            $entry->save();
        });
    }

    private function host(?string $referrer): string
    {
        $host = is_string($referrer) ? parse_url($referrer, PHP_URL_HOST) : null;

        return is_string($host) ? mb_substr(mb_strtolower($host), 0, self::REFERRER_MAX) : '';
    }
}
