<?php

namespace App\Support\Vault;

use Illuminate\Support\Facades\DB;

/**
 * Seals every registered column again with the current key after a key rotation, then runs the recompute callbacks
 * (derived values such as match keys). Values already sealed with the current key are skipped, so running it twice
 * is safe. Each write is conditional on the value that was read, so a concurrent change by the app is never
 * overwritten. Works in chunks, one transaction per chunk. A value that cannot be opened is skipped and listed by
 * table, column and id (unreadable()); the rest is finished. Reports counts and ids only, never values.
 */
final class VaultRotator
{
    private const CHUNK = 200;

    /** @var array<string, array{table: string, column: string, id: string}> */
    private array $unreadable = [];

    public function __construct(private readonly Vault $vault, private readonly SealedColumns $columns) {}

    /**
     * @return array<string, int> per table (and per recompute) the number of changed rows
     */
    public function rotate(bool $dryRun = false): array
    {
        $report = [];
        $this->unreadable = [];
        foreach ($this->columns->tables() as $table => $columns) {
            $report[$table] = $this->rotateTable($table, $columns, $dryRun);
        }
        if (! $dryRun) {
            foreach ($this->columns->recomputes() as $name => $callback) {
                $report[$name] = $callback($this->vault, fn (string $id) => $this->skip($name, '', $id));
            }
        }

        return $report;
    }

    /**
     * What the last run could not open.
     *
     * @return list<array{table: string, column: string, id: string}>
     */
    public function unreadable(): array
    {
        return array_values($this->unreadable);
    }

    private function skip(string $table, string $column, string $id): void
    {
        $this->unreadable["{$table}.{$column}.{$id}"] = ['table' => $table, 'column' => $column, 'id' => $id];
    }

    /**
     * @param  list<string>  $columns
     */
    private function rotateTable(string $table, array $columns, bool $dryRun): int
    {
        $changed = 0;
        DB::table($table)->select(['id', ...$columns])->orderBy('id')
            ->chunkById(self::CHUNK, function ($rows) use ($table, $columns, $dryRun, &$changed): void {
                DB::transaction(function () use ($rows, $table, $columns, $dryRun, &$changed): void {
                    foreach ($rows as $row) {
                        /** @var array<string, mixed> $values */
                        $values = (array) $row;
                        $updates = $this->resealed($table, $columns, $values);
                        if ($updates !== []) {
                            $changed++;
                        }
                        if ($dryRun) {
                            continue;
                        }
                        // Conditional per column: a value the app changed after this chunk was read stays as it
                        // is (it is already sealed with the current key), so the rotation never loses an update.
                        foreach ($updates as $column => $resealed) {
                            DB::table($table)->where('id', $values['id'])->where($column, $values[$column])
                                ->update([$column => $resealed]);
                        }
                    }
                });
            });

        return $changed;
    }

    /**
     * @param  list<string>  $columns
     * @param  array<string, mixed>  $row
     * @return array<string, string>
     */
    private function resealed(string $table, array $columns, array $row): array
    {
        $id = is_string($row['id'] ?? null) ? $row['id'] : '';
        $updates = [];
        foreach ($columns as $column) {
            $sealed = $row[$column] ?? null;
            if (! is_string($sealed) || $sealed === '' || $this->vault->isCurrent($sealed)) {
                continue;
            }
            $context = SealedJson::contextFor($table, $column, $id);
            try {
                $opened = $this->vault->open($sealed, $context);
            } catch (VaultException) {
                $this->skip($table, $column, $id);

                continue;
            }
            $updates[$column] = $this->vault->seal($opened, $context);
        }

        return $updates;
    }
}
