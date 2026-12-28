<?php

namespace App\Domains\Import;

/**
 * One record of the old site as input for ImportLedger::decide().
 */
final readonly class ImportSource
{
    /**
     * @param  string  $kind  kind in the report ("reis", "reisleider", ...)
     * @param  string  $key  old WordPress id, or the slug when the page has none
     * @param  string  $name  how the warnings call it, e.g. its address
     * @param  array<string, mixed>  $fields  what the old site says, per field
     */
    public function __construct(public string $kind, public string $key, public string $name, public array $fields) {}

    /**
     * @return array<string, string>
     */
    public function hashes(): array
    {
        return array_map(fn (mixed $value): string => hash('sha256', json_encode($value, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)), $this->fields);
    }
}
