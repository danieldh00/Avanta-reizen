<?php

namespace App\Domains\Audit;

use Illuminate\Console\Command;

/**
 * Removes audit entries past the retention period (24 months). Scheduled daily in routes/console.php.
 */
class PurgeAuditLogCommand extends Command
{
    protected $signature = 'audit:purge';

    protected $description = 'Remove audit log entries older than 24 months';

    public function handle(AuditLog $auditLog): int
    {
        $this->info('Verwijderd: '.$auditLog->purgeExpired());

        return self::SUCCESS;
    }
}
