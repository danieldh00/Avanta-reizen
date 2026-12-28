<?php

namespace App\Domains\Import;

/**
 * What an import run found and did, per kind (reistype en land, reisleider, reis, foto, ...): counts per outcome
 * (op de site, mislukt and the values of ImportOutcome) and the warnings, the ones that need a decision first.
 */
class ImportReport
{
    /** @var array<string, array<string, int>> */
    private array $counts = [];

    /** A kind counts as failed when more than this share of its pages could not be read, ... */
    private const MAX_FAILED_PERCENT = 5;

    /** ... but a few broken pages in a large site never stop the import. */
    private const ALWAYS_ALLOWED = 2;

    /** @var list<string> */
    private array $warnings = [];

    /** @var list<string> */
    private array $important = [];

    public function count(string $kind, string $outcome, int $amount = 1): void
    {
        $this->counts[$kind][$outcome] = ($this->counts[$kind][$outcome] ?? 0) + $amount;
    }

    /** @param  bool  $important  the office has to look at this one: listed first */
    public function warn(string $warning, bool $important = false): void
    {
        if ($important) {
            $this->important[] = $warning;
        } else {
            $this->warnings[] = $warning;
        }
    }

    /**
     * Why this run did not succeed (empty when it did): the old site has no trips or guides in its sitemap, or too
     * many pages of one kind could not be read. Single photos do not count.
     *
     * @return list<string>
     */
    public function failures(): array
    {
        $failures = [];
        foreach (['reis', 'reisleider'] as $kind) {
            if ($this->get($kind, 'op de site') === 0) {
                $failures[] = "de oude site noemt geen enkele {$kind}";
            }
        }
        foreach ($this->counts as $kind => $counts) {
            $total = $counts['op de site'] ?? 0;
            $failed = $counts['mislukt'] ?? 0;
            if ($total > 0 && $failed * 100 > $total * self::MAX_FAILED_PERCENT && ($failed > self::ALWAYS_ALLOWED || $failed >= $total)) {
                $failures[] = "{$kind}: {$failed} van {$total} niet gelezen";
            }
        }

        return $failures;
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
        return [...$this->important, ...$this->warnings];
    }

    /** The count of one outcome of one kind (0 when none). */
    public function get(string $kind, string $outcome): int
    {
        return $this->counts[$kind][$outcome] ?? 0;
    }
}
