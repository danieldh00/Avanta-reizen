<?php

namespace App\Domains\Settings;

use App\Domains\Audit\AuditEntry;
use App\Domains\Audit\AuditLog;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Reads and changes settings. Other domains read a setting with `get('<key>')`; that is the only way in (never the
 * Setting model). Order per setting: stored value, otherwise the default from the field definition. Stored values are
 * cached until the next change; the cache carries the version it was read under, and every change sets a new version
 * after its commit, so a slow reader can never put an old value back. Secrets are stored encrypted and never leave the server through this API: screens
 * only learn whether a secret is set.
 */
final class SettingsService
{
    private const CACHE_KEY = 'settings.values';

    private const VERSION_KEY = 'settings.version';

    /** @var array<string, mixed>|null */
    private ?array $stored = null;

    /** A change of this request is not committed yet: read past the cache, which still has the old values. */
    private bool $uncommitted = false;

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

        return $this->valueOf($field, $this->stored());
    }

    /**
     * The value of a setting straight from the database, past every cache: for a read-modify-write under a lock,
     * where a stale cached value would undo another request's change.
     */
    public function fresh(string $key): string|bool|int
    {
        $field = $this->registry->field($key) ?? throw new InvalidArgumentException("Unknown setting {$key}.");
        /** @var array<string, mixed> $stored */
        $stored = Setting::query()->where('key', $key)->pluck('value', 'key')->all();

        return $this->valueOf($field, $stored);
    }

    /**
     * @param  array<string, mixed>  $stored
     */
    private function valueOf(SettingField $field, array $stored): string|bool|int
    {
        if (! array_key_exists($field->key, $stored)) {
            return $field->default;
        }

        return $field->type === SettingType::Secret ? $this->decrypt($stored[$field->key]) : $field->coerce($stored[$field->key]);
    }

    /**
     * Saves the validated values of one section in a single transaction, with one audit entry naming the changed
     * keys (never the values). An empty secret keeps the current one; a secret in $clear is removed. A value equal to
     * the default removes the row.
     *
     * @param  array<string, mixed>  $values  validated input, key => value, only keys of this section
     * @param  list<string>  $clear  secrets of this section to remove
     * @return list<string> the keys that changed
     */
    public function update(SettingGroup $group, SettingSection $section, array $values, ?string $actorId, array $clear = []): array
    {
        $changed = [];
        DB::transaction(function () use ($group, $section, $values, $actorId, $clear, &$changed): void {
            foreach ($values as $key => $input) {
                $field = $this->fieldOf($section, $key);
                if ($this->store($field, $input, $actorId)) {
                    $changed[] = $key;
                }
            }
            foreach ($clear as $key) {
                if ($this->fieldOf($section, $key)->type === SettingType::Secret
                    && Setting::query()->where('key', $key)->delete() > 0 && ! in_array($key, $changed, true)) {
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
     * Changes an internal setting (SettingsRegistry::addInternal) in one transaction with the domain's own audit entry,
     * written only when the value really changes. Returns whether it changed.
     *
     * @param  array<string, bool|float|int|string|null>  $auditMetadata
     */
    public function updateInternal(string $key, string|bool|int $value, ?string $actorId, string $auditAction, array $auditMetadata = []): bool
    {
        $field = $this->registry->field($key);
        if ($field === null || ! $this->registry->isInternal($key) || $field->type === SettingType::Secret) {
            throw new InvalidArgumentException("Setting {$key} is not an internal setting.");
        }
        $changed = false;
        DB::transaction(function () use ($field, $value, $actorId, $auditAction, $auditMetadata, &$changed): void {
            $changed = $this->store($field, $value, $actorId);
            if ($changed) {
                $this->audit->record($auditAction, $actorId, null, $auditMetadata);
            }
        });
        $this->forget();

        return $changed;
    }

    /**
     * Takes over one stored value from another installation (the move from the previous CRM, docs/adr/0011): checks it
     * against the rules of the setting, then saves it exactly like an administrator's change would, without an audit
     * entry of its own (the caller records one for the whole move). With `$apply` false nothing is written, so the
     * caller can report counts first. A secret arrives in plain text and is stored encrypted.
     */
    public function restore(string $key, mixed $input, bool $apply): SettingRestore
    {
        $field = $this->registry->field($key);
        if ($field === null || $this->registry->isInternal($key)) {
            return SettingRestore::Unknown;
        }
        if (Validator::make(['value' => $input], ['value' => $field->rules()])->fails()) {
            return SettingRestore::Invalid;
        }
        $value = $field->normalise($input);
        if ($field->type === SettingType::Secret && $value === '') {
            return SettingRestore::Invalid;
        }
        if ($value === $this->fresh($key)) {
            return SettingRestore::Unchanged;
        }
        if ($apply) {
            DB::transaction(function () use ($field, $value): void {
                if ($field->type === SettingType::Secret) {
                    $this->write($field->key, Crypt::encryptString((string) $value), null);
                } elseif ($value === $field->default) {
                    Setting::query()->where('key', $field->key)->delete();
                } else {
                    $this->write($field->key, $value, null);
                }
            });
            $this->forget();
        }

        return SettingRestore::Saved;
    }

    /**
     * Whether an administrator chose the value of this setting here: it is stored, or it was changed before (setting it
     * back to the default removes the row, but not the choice).
     */
    public function isChosenHere(string $key): bool
    {
        return Setting::query()->where('key', $key)->exists()
            || AuditEntry::query()->where('action', 'settings.updated')
                ->whereRaw("? = ANY (string_to_array(metadata->>'keys', ','))", [$key])->exists();
    }

    private function fieldOf(SettingSection $section, string $key): SettingField
    {
        return $section->field($key) ?? throw new InvalidArgumentException("Setting {$key} is not in section {$section->id}.");
    }

    /**
     * Writes one setting; returns whether it changed.
     */
    private function store(SettingField $field, mixed $input, ?string $actorId): bool
    {
        if ($field->type === SettingType::Secret) {
            $secret = $field->normalise($input);
            if ($secret === '' || $secret === $this->fresh($field->key)) {
                return false;
            }

            return $this->write($field->key, Crypt::encryptString((string) $secret), $actorId);
        }

        $value = $field->normalise($input);
        if ($value === $this->fresh($field->key)) {
            return false;
        }
        if ($value === $field->default) {
            Setting::query()->where('key', $field->key)->delete();

            return true;
        }

        return $this->write($field->key, $value, $actorId);
    }

    /**
     * Inserts or overwrites atomically, so two administrators saving the same new key at once both succeed (the last
     * one wins) instead of one hitting the unique index.
     */
    private function write(string $key, string|bool|int $value, ?string $actorId): bool
    {
        $now = now();
        Setting::query()->upsert(
            [['id' => (string) Str::uuid7(), 'key' => $key, 'value' => json_encode($value, JSON_THROW_ON_ERROR), 'updated_by' => $actorId, 'created_at' => $now, 'updated_at' => $now]],
            ['key'],
            ['value', 'updated_by', 'updated_at'],
        );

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
        if ($this->uncommitted) {
            return $this->load();
        }
        if ($this->stored !== null) {
            return $this->stored;
        }
        $version = '';
        $cached = null;
        // One query for both keys.
        foreach ($this->cache->getMultiple([self::VERSION_KEY, self::CACHE_KEY]) as $key => $value) {
            if ($key === self::VERSION_KEY) {
                $version = is_string($value) ? $value : '';
            } else {
                $cached = $value;
            }
        }
        if (is_array($cached) && ($cached['version'] ?? null) === $version && is_array($cached['values'] ?? null)) {
            /** @var array<string, mixed> $values */
            $values = $cached['values'];

            return $this->stored = $values;
        }
        // The version was read before the values: when a change commits in between, this entry is already outdated.
        $values = $this->load();
        $this->cache->forever(self::CACHE_KEY, ['version' => $version, 'values' => $values]);

        return $this->stored = $values;
    }

    /**
     * @return array<string, mixed>
     */
    private function load(): array
    {
        /** @var array<string, mixed> $values */
        $values = Setting::query()->pluck('value', 'key')->all();

        return $values;
    }

    /**
     * Makes every cached copy outdated, after the commit of the outermost transaction (at once without one).
     */
    private function forget(): void
    {
        $this->stored = null;
        $this->uncommitted = true;
        DB::afterCommit(function (): void {
            $this->uncommitted = false;
            $this->stored = null;
            $this->cache->forever(self::VERSION_KEY, (string) Str::uuid());
        });
    }
}
