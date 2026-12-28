<?php

namespace App\Domains\Audit;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Writes the audit log. Metadata holds ids and reasons only: never passwords, tokens or personal data. The IP
 * address is stored shortened (IPv4 /24, IPv6 /48), see docs/avg/VERWERKINGSREGISTER.md.
 */
class AuditLog
{
    /** Retention of the audit log; the database trigger enforces the same limit (migration 0003). */
    public const RETENTION_MONTHS = 24;

    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, scalar|null>  $metadata
     */
    public function record(string $action, ?string $actorId = null, ?Model $subject = null, array $metadata = []): AuditEntry
    {
        $key = $subject?->getKey();

        // The clock of the application, not the start of the database transaction (the column default): the import compares
        // this time with the moment it wrote a row itself.
        return AuditEntry::forceCreate([
            'occurred_at' => now(),
            'actor_id' => $actorId,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => is_string($key) ? $key : null,
            'ip' => $this->shortenedIp(),
            'metadata' => $metadata,
        ]);
    }

    /**
     * Removes entries older than the retention period. The trigger only allows this inside a transaction that sets
     * avanta.audit_purge, and only for rows past the same limit, so a mistake here cannot remove recent entries.
     *
     * @return int number of removed entries
     */
    public function purgeExpired(): int
    {
        return DB::transaction(function (): int {
            DB::statement("SELECT set_config('avanta.audit_purge', 'on', true)");

            return DB::table('audit_log')
                ->where('occurred_at', '<', now()->subMonths(self::RETENTION_MONTHS))
                ->delete();
        });
    }

    private function shortenedIp(): ?string
    {
        $ip = $this->request->ip();

        return $ip === null ? null : IpUtils::anonymize($ip, 1, 10);
    }
}
