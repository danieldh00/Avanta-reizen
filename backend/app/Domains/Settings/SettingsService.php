<?php

namespace App\Domains\Settings;

use App\Domains\Audit\AuditLog;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Reads and changes settings. Other domains read a setting with `get('<key>')`; that is the only way in (never the
 * Setting model). Order per setting: stored value, otherwise the default from the field definition. Stored values are
 * cached until the next change. Secrets are stored encrypted and never leave the server through this API: screens
 * only learn whether a secret is set.
 */
final class SettingsService
{
    private const CACHE_KEY = 'settings.values';

    /** @var array<string, mixed>|null */
    private ?array $stored = null;

    public function __construct(
        private readonly SettingsRegistry $registry,
        private readonly Cache $cache,
        private readonly AuditLog $audit,
    ) {}

    /**
     * The current value of a setting; for a secret the decrypted value (server-side use only).
     */
    public function get(string $key): string|bool|int
    {
        $field = $this->registry->field($key) ?? throw new InvalidArgumentException("Unknown setting {$key}.");
        $stored = $this->stored();
        if (! array_key_exists($key, $stored)) {
            return $field->default;
        }

        return $field->type === SettingType::Secret ? $this->decrypt($stored[$key]) : $field->coerce($stored[$key]);
    }

    /** Whether a secret (or any setting) has a stored value. */
    public function isStored(string $key): bool
    {
        return array_key_exists($key, $this->stored());
    }

    /**
     * Saves the validated values of one section in a single transaction, with one audit entry naming the changed
     * keys (never the values). An empty secret keeps the current one. A value equal to the default removes the row.
     *
     * @param  array<string, mixed>  $values  validated input, key => value, only keys of this section
     * @return list<string> the keys that changed
     */
    public function update(SettingGroup $group, SettingSection $section, array $values, ?string $actorId): array
    {
        $changed = [];
        DB::transaction(function () use ($group, $section, $values, $actorId, &$changed): void {
            foreach ($values as $key => $input) {
                $field = $section->field($key) ?? throw new InvalidArgumentException("Setting {$key} is not in section {$section->id}.");
                if ($this->store($field, $input, $actorId)) {
                    $changed[] = $key;
                }
            }
            if ($changed !== []) {
                $this->audit->record('settings.updated', $actorId, null, [
                    'group' => $group->id,
                    'section' => $section->id,
                    'keys' => implode(',', $changed),
                ]);
            }
        });
        $this->forget();

        return $changed;
    }

    /**
     * Writes one setting; returns whether it changed.
     */
    private function store(SettingField $field, mixed $input, ?string $actorId): bool
    {
        if ($field->type === SettingType::Secret) {
            $secret = $field->normalise($input);
            if ($secret === '' || $secret === $this->get($field->key)) {
                return false;
            }

            return $this->write($field->key, Crypt::encryptString((string) $secret), $actorId);
        }

        $value = $field->normalise($input);
        if ($value === $this->get($field->key)) {
            return false;
        }
        if ($value === $field->default) {
            Setting::query()->where('key', $field->key)->delete();

            return true;
        }

        return $this->write($field->key, $value, $actorId);
    }

    private function write(string $key, string|bool|int $value, ?string $actorId): bool
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $actorId]);

        return true;
    }

    private function decrypt(mixed $stored): string
    {
        if (! is_string($stored)) {
            return '';
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            // A secret encrypted with another APP_KEY cannot be read; treat it as not set rather than failing.
            return '';
        }
    }

    /**
     * All stored values, key => raw value, from the cache or the database.
     *
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        return $this->stored ??= $this->cache->rememberForever(self::CACHE_KEY, function (): array {
            /** @var array<string, mixed> $values */
            $values = Setting::query()->pluck('value', 'key')->all();

            return $values;
        });
    }

    private function forget(): void
    {
        $this->stored = null;
        $this->cache->forget(self::CACHE_KEY);
    }
}
