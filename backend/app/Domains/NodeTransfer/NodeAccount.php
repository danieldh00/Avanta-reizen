<?php

namespace App\Domains\NodeTransfer;

/**
 * One user of the previous CRM as the export tool describes it. The password hash and the two-factor secret are
 * secrets: this object never prints them (no __toString, no exception message with a value).
 */
final readonly class NodeAccount
{
    public function __construct(
        public string $email,
        public string $name,
        public string $role,
        public bool $active,
        public string $passwordHash,
        public ?string $guideSlug,
        public ?string $lastLoginAt,
        public ?string $createdAt,
        public ?string $twoFactorSecret,
        public ?string $twoFactorConfirmedAt,
    ) {}
}
