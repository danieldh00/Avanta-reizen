<?php

namespace App\Domains\Persons;

use Closure;
use Illuminate\Container\Attributes\Singleton;

/**
 * Extra sheets for the inspection export, registered by other domains (bookings, payments) in their provider. Each
 * sheet gets the person and answers rows, the first one the header. Keeps the export complete without Persons
 * knowing those tables.
 */
#[Singleton]
final class InspectionSheets
{
    /** @var array<string, Closure(Person): list<list<string|int|float>>> */
    private array $sheets = [];

    /**
     * @param  Closure(Person): list<list<string|int|float>>  $rows
     */
    public function register(string $name, Closure $rows): self
    {
        $this->sheets[$name] = $rows;

        return $this;
    }

    /**
     * @return array<string, list<list<string|int|float>>>
     */
    public function for(Person $person): array
    {
        return array_map(fn (Closure $rows): array => $rows($person), $this->sheets);
    }
}
