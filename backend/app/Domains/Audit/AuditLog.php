<?php

namespace App\Domains\Audit;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Writes the audit log. Metadata holds ids and reasons only: never passwords, tokens or personal data. The IP
 * address is stored shortened (IPv4 /24, IPv6 /48), see docs/avg/VERWERKINGSREGISTER.md.
 */
class AuditLog
{
    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, scalar|null>  $metadata
     */
    public function record(string $action, ?string $actorId = null, ?Model $subject = null, array $metadata = []): AuditEntry
    {
        $key = $subject?->getKey();

        return AuditEntry::create([
            'actor_id' => $actorId,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => is_string($key) ? $key : null,
            'ip' => $this->shortenedIp(),
            'metadata' => $metadata,
        ]);
    }

    private function shortenedIp(): ?string
    {
        $ip = $this->request->ip();

        return $ip === null ? null : IpUtils::anonymize($ip, 1, 10);
    }
}
