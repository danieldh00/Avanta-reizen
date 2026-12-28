<?php

namespace App\Domains\Monitoring;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * What the back-up container (ops/backup/backup.sh) reports in its status directory: backup.json with the last back-up
 * that succeeded and whether the last attempt did, and restore-test.json with the outcome of the last restore test.
 */
final class BackupStatus
{
    /** Whether this environment has a back-up service at all. */
    public function available(): bool
    {
        return $this->directory() !== '';
    }

    /** Whether the last attempt failed. */
    public function lastAttemptFailed(): bool
    {
        return ($this->read('backup.json')['ok'] ?? null) === false;
    }

    /** When the newest complete back-up was made, or null when there is none (or no readable status yet). */
    public function lastSuccess(): ?CarbonImmutable
    {
        return $this->time($this->read('backup.json')['lastSuccess'] ?? null);
    }

    /** Outcome of the last restore test: geslaagd, waarschuwing, mislukt, or null before the first one. */
    public function restoreTestState(): ?string
    {
        $state = $this->read('restore-test.json')['state'] ?? null;

        return is_string($state) ? $state : null;
    }

    public function restoreTestFinished(): ?CarbonImmutable
    {
        return $this->time($this->read('restore-test.json')['finished'] ?? null);
    }

    private function directory(): string
    {
        $directory = config('backup.status_dir');

        return is_string($directory) ? rtrim($directory, '/') : '';
    }

    /**
     * @return array<mixed>
     */
    private function read(string $file): array
    {
        $path = $this->directory().'/'.$file;
        $content = $this->available() && is_file($path) ? @file_get_contents($path) : false;
        $values = $content === false ? null : json_decode($content, true);

        return is_array($values) ? $values : [];
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
