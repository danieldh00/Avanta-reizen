<?php

namespace App\Domains\NodeTransfer;

use InvalidArgumentException;
use JsonException;

/**
 * What the export tool of the previous CRM (app/tools/export-crm-accounts.js) sends: users and stored settings as
 * one JSON document on standard input. The document holds secrets (password hashes, two-factor secrets, secret
 * settings), so it only ever travels through a pipe, never through a file or the log.
 *
 * Reading is strict about the structure (anything that is not what the tool writes stops the whole move) and tolerant
 * about single users: a user with an unusable field is kept as `rejected` so the report can count it.
 */
final readonly class NodePayload
{
    public const VERSION = 1;

    /**
     * @param  list<NodeAccount>  $accounts
     * @param  int  $rejectedAccounts  users in the document that lack a required field
     * @param  array<string, mixed>  $settings  setting key of the previous CRM => stored value (secrets in plain text)
     */
    public function __construct(
        public array $accounts,
        public int $rejectedAccounts,
        public array $settings,
    ) {}

    /**
     * @throws InvalidArgumentException when the text is not a document of this version
     */
    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('De invoer is geen geldige JSON.');
        }
        if (! is_array($data) || ($data['version'] ?? null) !== self::VERSION || ! is_array($data['users'] ?? null) || ! is_array($data['settings'] ?? null)) {
            throw new InvalidArgumentException('De invoer komt niet van het exporthulpmiddel (versie '.self::VERSION.').');
        }

        $accounts = [];
        $rejected = 0;
        foreach ($data['users'] as $user) {
            $account = is_array($user) ? self::account($user) : null;
            if ($account === null) {
                $rejected++;
            } else {
                $accounts[] = $account;
            }
        }

        $settings = [];
        foreach ($data['settings'] as $setting) {
            if (is_array($setting) && is_string($setting['key'] ?? null) && array_key_exists('value', $setting)) {
                $settings[$setting['key']] = $setting['value'];
            }
        }

        return new self($accounts, $rejected, $settings);
    }

    /**
     * @param  array<mixed>  $user
     */
    private static function account(array $user): ?NodeAccount
    {
        $email = $user['email'] ?? null;
        $name = $user['name'] ?? null;
        $role = $user['role'] ?? null;
        $hash = $user['passwordHash'] ?? null;
        if (! is_string($email) || ! is_string($name) || ! is_string($role) || ! is_string($hash) || $email === '' || $hash === '') {
            return null;
        }
        $twoFactor = is_array($user['twoFactor'] ?? null) ? $user['twoFactor'] : [];

        return new NodeAccount(
            email: mb_strtolower(trim($email)),
            name: trim($name),
            role: $role,
            active: ($user['active'] ?? true) !== false,
            passwordHash: $hash,
            guideSlug: self::text($user['guideSlug'] ?? null),
            lastLoginAt: self::text($user['lastLoginAt'] ?? null),
            createdAt: self::text($user['createdAt'] ?? null),
            twoFactorSecret: self::text($twoFactor['secret'] ?? null),
            twoFactorConfirmedAt: self::text($twoFactor['confirmedAt'] ?? null),
        );
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
