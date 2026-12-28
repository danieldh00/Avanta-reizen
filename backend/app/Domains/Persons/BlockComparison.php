<?php

namespace App\Domains\Persons;

/**
 * One sealed block of two persons that may be merged: the contents of both sides, whether they contradict each other
 * and whether the consent for it has ended. Never send the contents to the screen, only the two booleans.
 */
final readonly class BlockComparison
{
    /** The fields of one travel document: they belong together and are never mixed. */
    private const DOCUMENT = ['document_type', 'document_number', 'document_valid_until'];

    /**
     * @param  array<string, string>  $kept  of the person that stays
     * @param  array<string, string>  $removed  of the duplicate
     * @param  bool  $consentEnded  the latest art. 9 action of either side is a withdrawal: nothing of the block stays
     */
    public function __construct(public PersonBlock $block, public array $kept, public array $removed, public bool $consentEnded) {}

    /** Whether a field is filled on both sides with something else: then the user must choose. */
    public function differs(): bool
    {
        if ($this->consentEnded) {
            return false;
        }
        foreach ($this->kept as $name => $value) {
            if (isset($this->removed[$name]) && PersonRegistry::comparable($value) !== PersonRegistry::comparable($this->removed[$name])) {
                return true;
            }
        }

        return false;
    }

    /**
     * The block after merging: fill (keep, complete the empty fields), keep or remove (take the duplicate's).
     *
     * @return array<string, string>
     */
    public function result(string $choice): array
    {
        return match (true) {
            $this->consentEnded => [],
            $choice === 'keep' => $this->kept,
            $choice === 'remove' => $this->removed,
            default => $this->filled(),
        };
    }

    /**
     * @return array<string, string>
     */
    private function filled(): array
    {
        $document = array_flip(self::DOCUMENT);
        $keptNumber = PersonRegistry::comparable($this->kept['document_number'] ?? '');
        $removedNumber = PersonRegistry::comparable($this->removed['document_number'] ?? '');
        // Another number, or a number on one side only: the document comes from one side as a whole, so an old number
        // never gets a new expiry date. The same document (or none) on both sides: each side completes the other.
        if ($this->block === PersonBlock::Identity && $keptNumber !== $removedNumber) {
            $source = $keptNumber !== '' ? $this->kept : $this->removed;

            return array_diff_key($this->kept, $document) + array_diff_key($this->removed, $document) + array_intersect_key($source, $document);
        }

        return $this->kept + $this->removed;
    }
}
