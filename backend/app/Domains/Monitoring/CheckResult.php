<?php

namespace App\Domains\Monitoring;

/**
 * The outcome of one check with a Dutch explanation (no personal data, addresses or tokens).
 */
final readonly class CheckResult
{
    public function __construct(public CheckState $state, public string $message) {}

    public static function ok(string $message): self
    {
        return new self(CheckState::Ok, $message);
    }

    public static function warn(string $message): self
    {
        return new self(CheckState::Warn, $message);
    }

    public static function error(string $message): self
    {
        return new self(CheckState::Error, $message);
    }

    public static function off(string $message): self
    {
        return new self(CheckState::Off, $message);
    }
}
