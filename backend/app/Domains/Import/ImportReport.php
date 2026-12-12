<?php

namespace App\Domains\Import;

/**
 * What an import run found and did, per kind (reistype en land, reisleider, reis, foto, ...): counts per outcome
 * (op de site, nieuw, bijgewerkt, bestaat al, overgeslagen, mislukt) and the warnings.
 */
class ImportReport
{
    /** @var array<string, array<string, int>> */
    private array $counts = [];

    /** @var list<string> */
    private array $warnings = [];

    public function count(string $kind, string $outcome, int $amount = 1): void
    {
        $this->counts[$kind][$outcome] = ($this->counts[$kind][$outcome] ?? 0) + $amount;
    }

    public function warn(string $warning): void
    {
        $this->warnings[] = $warning;
    }

    /**
     * @return array<string, array<string, int>>
     */
    public function counts(): array
    {
        return $this->counts;
    }

    /**
     * @return list<string>
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /** The count of one outcome of one kind (0 when none). */
    public function get(string $kind, string $outcome): int
    {
        return $this->counts[$kind][$outcome] ?? 0;
    }
}
