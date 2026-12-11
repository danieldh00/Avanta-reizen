<?php

namespace App\Support\Vault;

/**
 * The master keys of the vault: the current key (seals) and the previous keys (only open, after a rotation).
 * Each key has a public id (HMAC of a fixed text) that is part of every sealed value, so opening picks the right key
 * without trying them all. The id reveals nothing about the key. See docs/beveiliging/SLEUTELBELEID.md.
 */
final class VaultKeyring
{
    /** Length of a key id in hex characters; the same as in the old app, so its sealed values stay readable. */
    private const KEY_ID_LENGTH = 16;

    /** Fixed text for the key id; must not change (it is in every sealed value). */
    private const KEY_ID_LABEL = 'avanta-kluis-sleutel-id';

    /** @var array<string, string> key id => binary key, current first */
    private readonly array $keysById;

    /**
     * @param  string  $current  binary key of 32 bytes
     * @param  list<string>  $previous  binary keys of 32 bytes, newest first
     */
    private function __construct(private readonly string $current, array $previous)
    {
        $keys = [self::idOf($current) => $current];
        foreach ($previous as $key) {
            $keys += [self::idOf($key) => $key];
        }
        $this->keysById = $keys;
    }

    /**
     * Builds a keyring from hex keys (64 characters each).
     *
     * @param  list<string>  $previousHex
     *
     * @throws VaultException when a key is not 64 hex characters
     */
    public static function fromHex(string $currentHex, array $previousHex = []): self
    {
        return new self(self::parse($currentHex), array_map(self::parse(...), $previousHex));
    }

    /**
     * Reads the keys from config/vault.php: the environment variable first, then the secret file.
     *
     * @throws VaultException when there is no master key or a key is malformed
     */
    public static function fromConfig(): self
    {
        $current = self::stringConfig('vault.key');
        if ($current === '') {
            $file = self::stringConfig('vault.key_file');
            $current = $file === '' ? '' : self::readFile($file);
        }
        if ($current === '') {
            throw new VaultException('Vault master key is missing (AVANTA_MASTER_KEY or AVANTA_MASTER_KEY_FILE).');
        }

        $previous = explode(',', self::stringConfig('vault.previous_keys'));
        $previousFile = self::stringConfig('vault.previous_keys_file');
        if (trim(implode('', $previous)) === '' && $previousFile !== '') {
            $previous = explode("\n", self::readFile($previousFile));
        }
        $previous = array_values(array_filter(
            array_map(trim(...), $previous),
            fn (string $entry): bool => $entry !== '' && ! str_starts_with($entry, '#'),
        ));

        return self::fromHex(trim($current), $previous);
    }

    /** Id of the current key. */
    public function currentId(): string
    {
        return self::idOf($this->current);
    }

    /** The current binary key. */
    public function current(): string
    {
        return $this->current;
    }

    /** The binary key with this id, or null when the keyring does not know it. */
    public function find(string $id): ?string
    {
        return $this->keysById[$id] ?? null;
    }

    /**
     * The previous binary keys, newest first (the current key excluded).
     *
     * @return list<string>
     */
    public function previous(): array
    {
        return array_values(array_slice($this->keysById, 1));
    }

    private static function idOf(string $key): string
    {
        return substr(hash_hmac('sha256', self::KEY_ID_LABEL, $key), 0, self::KEY_ID_LENGTH);
    }

    private static function parse(string $hex): string
    {
        if (preg_match('/\A[0-9a-f]{64}\z/i', $hex) !== 1) {
            throw new VaultException('A vault key must be 64 hex characters.');
        }

        return (string) hex2bin($hex);
    }

    private static function stringConfig(string $key): string
    {
        $value = config($key);

        return is_string($value) ? $value : '';
    }

    private static function readFile(string $path): string
    {
        $contents = is_readable($path) ? file_get_contents($path) : false;
        if ($contents === false) {
            throw new VaultException('Vault key file is not readable.');
        }

        return trim($contents);
    }
}
