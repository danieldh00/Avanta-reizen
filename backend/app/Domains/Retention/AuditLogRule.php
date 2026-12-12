<?php

namespace App\Domains\Retention;

use App\Domains\Audit\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Audit log rows older than 24 months (AuditLog::RETENTION_MONTHS; the database refuses earlier deletes). Replaces
 * nothing: audit:purge keeps its own schedule, both are safe to run.
 */
final class AuditLogRule implements RetentionRule
{
    public function __construct(private readonly AuditLog $audit) {}

    public function key(): string
    {
        return 'audit_log';
    }

    public function label(): string
    {
        return 'Auditlog ouder dan 24 maanden';
    }

    public function count(CarbonImmutable $now): int
    {
        return DB::table('audit_log')->where('occurred_at', '<', $now->subMonths(AuditLog::RETENTION_MONTHS))->count();
    }

    public function purge(CarbonImmutable $now): int
    {
        return $this->audit->purgeExpired();
    }

    public function alwaysRuns(): bool
    {
        return true;
    }
}
