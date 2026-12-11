<?php

namespace App\Support\Vault;

use Illuminate\Container\Attributes\Singleton;

/**
 * Seals JSON values with AES-256-GCM in the format of the old app: `v2.<key id>.<iv>.<tag>.<data>` (iv, tag and
 * data in base64url). A context (AAD, for example `persons:health_data:<uuid>`) is required: a sealed value only
 * opens for the record and column it was made for, so copying it to another row fails. Opening picks the key by its
 * id, so values sealed before a key rotation stay readable until `vault:rotate` has sealed them again.
 *
 * Derived keys (HKDF-SHA256, info `avanta:<purpose>`) keep the master key from being used for two things, for
 * example the HMAC of `persons.match_key`. See docs/beveiliging/SLEUTELBELEID.md.
 */
#[Singleton]
final class Vault
{
    /** Format version with key id; the old app also reads it. */
    private const VERSION = 'v2';

    private const CIPHER = 'aes-256-gcm';

    private const IV_BYTES = 12;

    private const TAG_BYTES = 16;

    private readonly VaultKeyring $keyring;

    /** Without a keyring the keys come from config/vault.php (the container passes none). */
    public function __construct(?VaultKeyring $keyring = null)
    {
        $this->keyring = $keyring ?? VaultKeyring::fromConfig();
    }

    /** Id of the current key (public, appears in every sealed value). */
    public function keyId(): string
    {
        return $this->keyring->currentId();
    }

    /**
     * Seals a JSON value with the current key.
     *
     * @throws VaultException when the context is empty or the value cannot be encoded
     */
    public function seal(mixed $value, string $context): string
    {
        self::assertContext($context);
        try {
            $json = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (\JsonException) {
            throw new VaultException('Value cannot be sealed: not encodable as JSON.');
        }

        $iv = random_bytes(self::IV_BYTES);
        $tag = '';
        $data = openssl_encrypt($json, self::CIPHER, $this->keyring->current(), OPENSSL_RAW_DATA, $iv, $tag, $context, self::TAG_BYTES);
        if ($data === false) {
            throw new VaultException('Sealing failed.');
        }

        return implode('.', [self::VERSION, $this->keyId(), self::encode($iv), self::encode($tag), self::encode($data)]);
    }

    /**
     * Opens a value made by seal() with the same context.
     *
     * @throws VaultException on an unknown format or key id, or when the key, context or data do not match
     */
    public function open(string $sealed, string $context): mixed
    {
        self::assertContext($context);
        $parts = explode('.', $sealed);
        if (count($parts) !== 5 || $parts[0] !== self::VERSION) {
            throw new VaultException('Unknown vault format.');
        }
        [, $id, $iv, $tag, $data] = $parts;
        $key = $this->keyring->find($id);
        if ($key === null) {
            throw new VaultException('Unknown vault key.');
        }

        $iv = self::decode($iv);
        $tag = self::decode($tag);
        if (strlen($iv) !== self::IV_BYTES || strlen($tag) !== self::TAG_BYTES) {
            throw new VaultException('Unknown vault format.');
        }
        $json = openssl_decrypt(self::decode($data), self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, $context);
        if ($json === false) {
            throw new VaultException('Sealed value does not open (key, context or data do not match).');
        }

        try {
            return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new VaultException('Sealed value is not valid JSON.');
        }
    }

    /** Whether a sealed value already uses the current key (then a rotation can skip it). */
    public function isCurrent(string $sealed): bool
    {
        $parts = explode('.', $sealed, 3);

        return $parts[0] === self::VERSION && ($parts[1] ?? '') === $this->keyId();
    }

    /**
     * A separate key for one purpose (HKDF-SHA256 of the current master key), for example `persons:match`.
     *
     * @return string binary key of 32 bytes
     */
    public function deriveKey(string $purpose): string
    {
        return self::derive($this->keyring->current(), $purpose);
    }

    /**
     * The same derived key from each previous master key, newest first: values computed before a rotation (such as
     * a match key) stay findable until the rotation has recomputed them.
     *
     * @return list<string> binary keys of 32 bytes
     */
    public function previousDerivedKeys(string $purpose): array
    {
        return array_map(fn (string $key): string => self::derive($key, $purpose), $this->keyring->previous());
    }

    private static function derive(string $key, string $purpose): string
    {
        if ($purpose === '') {
            throw new VaultException('Purpose of a derived key is missing.');
        }

        return hash_hkdf('sha256', $key, 32, 'avanta:'.$purpose);
    }

    private static function assertContext(string $context): void
    {
        if ($context === '') {
            throw new VaultException('Vault context is missing.');
        }
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function decode(string $text): string
    {
        $bytes = base64_decode(strtr($text, '-_', '+/'), true);

        return $bytes === false ? '' : $bytes;
    }
}
