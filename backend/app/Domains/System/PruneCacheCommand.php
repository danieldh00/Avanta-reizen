<?php

namespace App\Domains\System;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Deletes expired rows of the database cache and its locks. The cache store only removes a row when the same key is
 * asked for again, so without this the tables (and the backup) keep growing. Scheduled every hour in routes/console.php.
 */
class PruneCacheCommand extends Command
{
    protected $signature = 'avanta:prune-cache';

    protected $description = 'Verwijdert verlopen regels uit de cache in de database';

    public function handle(): int
    {
        $now = now()->getTimestamp();
        $removed = DB::table('cache')->where('expiration', '<', $now)->delete() + DB::table('cache_locks')->where('expiration', '<', $now)->delete();
        $this->info('Verwijderd: '.$removed);

        return self::SUCCESS;
    }
}
