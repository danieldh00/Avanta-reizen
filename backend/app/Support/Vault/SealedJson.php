<?php

namespace App\Support\Vault;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent cast for a sealed block of fields: in PHP an array (or null), in the database a vault string with the
 * context `<table>:<column>:<id>` (the same as `persons:<block>:<id>` in the old app). An empty array is stored as
 * null. The record needs its uuid before sealing, so a new model gets its id here when it has none yet.
 *
 * Usage: `'health_data' => SealedJson::class` in casts(). Never log or audit the opened value.
 *
 * @implements CastsAttributes<array<string, mixed>|null, mixed>
 */
final class SealedJson implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>|null
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        $opened = app(Vault::class)->open($value, self::context($model, $key));
        if (! is_array($opened)) {
            throw new VaultException('Sealed block is not an object.');
        }

        /** @var array<string, mixed> $opened */
        return $opened;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return string|array<string, string>|null the sealed value, with the new id when the record had none
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): string|array|null
    {
        if ($value === null || $value === []) {
            return null;
        }
        if (! is_array($value)) {
            throw new VaultException('A sealed block must be an array.');
        }
        if ($model->getKey() !== null) {
            return app(Vault::class)->seal($value, self::context($model, $key));
        }
        // Eloquent replaces the attributes with what this method returns, so the new id goes in the result.
        $id = $model->newUniqueId();
        if (! is_string($id)) {
            throw new VaultException('A sealed block needs a model with uuids.');
        }
        $model->setAttribute($model->getKeyName(), $id);

        return [$key => app(Vault::class)->seal($value, self::contextFor($model->getTable(), $key, $id)), $model->getKeyName() => $id];
    }

    /** The context (AAD) of one column of one record. */
    public static function context(Model $model, string $column): string
    {
        $id = $model->getKey();
        if (! is_string($id) || $id === '') {
            throw new VaultException('A sealed block needs the id of its record.');
        }

        return self::contextFor($model->getTable(), $column, $id);
    }

    /** The context (AAD) of one column of one record, from plain values (for the key rotation). */
    public static function contextFor(string $table, string $column, string $id): string
    {
        return $table.':'.$column.':'.$id;
    }
}
