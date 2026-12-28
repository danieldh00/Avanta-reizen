<?php

namespace App\Support\Vault;

use Illuminate\Container\Attributes\Singleton;

/**
 * Which tables have sealed columns, for the key rotation. A domain registers its sealed columns in its service
 * provider; a value derived from the master key (such as a match key) gets a recompute callback that the rotation
 * runs after re-sealing.
 */
#[Singleton]
final class SealedColumns
{
    /** @var array<string, list<string>> table => sealed columns */
    private array $tables = [];

    /** @var array<string, \Closure(Vault, \Closure(string): mixed): int> name => recompute callback, returns the number of changed rows */
    private array $recomputes = [];

    /**
     * @param  list<string>  $columns
     */
    public function register(string $table, array $columns): void
    {
        $this->tables[$table] = array_values(array_unique([...($this->tables[$table] ?? []), ...$columns]));
    }

    /**
     * @param  \Closure(Vault, \Closure(string): mixed): int  $callback  returns the number of changed rows; calls its second argument with the id of a row it cannot open
     */
    public function registerRecompute(string $name, \Closure $callback): void
    {
        $this->recomputes[$name] = $callback;
    }

    /**
     * @return array<string, list<string>>
     */
    public function tables(): array
    {
        return $this->tables;
    }

    /**
     * @return array<string, \Closure(Vault, \Closure(string): mixed): int>
     */
    public function recomputes(): array
    {
        return $this->recomputes;
    }
}
