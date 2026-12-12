<?php

namespace App\Domains\Identity;

use Normalizer;

/**
 * Checks the password hashes of the previous CRM (Node, `scrypt$<N>$<r>$<p>$<salt>$<hash>`, salt and hash in
 * base64url). PHP has no scrypt of its own, so this is scrypt (RFC 7914) in plain PHP on top of PBKDF2 from the
 * standard library. It is slow (about 3 seconds for the settings of the old CRM) and only meant for the one login
 * after the move: LegacyScryptHasher::needsRehash makes the login store a bcrypt hash right away.
 *
 * The old CRM normalises a password to Unicode form NFKC before hashing; so does this class, otherwise a password
 * with accents or ligatures would not match. Passwords longer than the old CRM accepted are refused outright, which
 * keeps the cost of a hostile request bounded.
 */
final class LegacyScrypt
{
    /** The prefix every old hash starts with. */
    public const PREFIX = 'scrypt$';

    /** Longest password the old CRM hashed. */
    private const MAX_PASSWORD_LENGTH = 200;

    /** Limits of the old CRM for the cost settings; a hash outside them is never read (memory and time). */
    private const MAX_COST = 2 ** 20;

    private const MAX_BLOCK_SIZE = 32;

    private const MAX_PARALLELISM = 16;

    private const MASK = 0xFFFFFFFF;

    /** Whether the stored value is a hash of the old CRM (the format may still be broken, see verify()). */
    public static function isLegacy(?string $stored): bool
    {
        return $stored !== null && str_starts_with($stored, self::PREFIX);
    }

    /**
     * Whether the stored value has the structure of an old hash with sane settings, without computing anything.
     */
    public static function isWellFormed(string $stored): bool
    {
        return self::parse($stored) !== null;
    }

    /**
     * Checks a password against an old hash in constant time. A hash that cannot be read never matches.
     */
    public static function verify(string $password, string $stored): bool
    {
        $parsed = self::parse($stored);
        if ($parsed === null || strlen($parsed['hash']) !== 64 || mb_strlen($password) > self::MAX_PASSWORD_LENGTH) {
            return false;
        }
        $normalised = Normalizer::normalize($password, Normalizer::FORM_KC);
        $derived = self::derive(is_string($normalised) ? $normalised : $password, $parsed['salt'], $parsed['cost'], $parsed['blockSize'], $parsed['parallelism'], 64);

        return hash_equals($parsed['hash'], $derived);
    }

    /**
     * scrypt as in RFC 7914: PBKDF2-HMAC-SHA256 with one round on both sides of the memory-hard ROMix.
     *
     * @param  int<1, max>  $blockSize
     * @param  int<1, max>  $parallelism
     * @param  int<1, max>  $length
     */
    public static function derive(string $password, string $salt, int $cost, int $blockSize, int $parallelism, int $length): string
    {
        $blockBytes = 128 * $blockSize;
        $blocks = hash_pbkdf2('sha256', $password, $salt, 1, $parallelism * $blockBytes, true);
        $mixed = '';
        for ($index = 0; $index < $parallelism; $index++) {
            $mixed .= self::roMix(substr($blocks, $index * $blockBytes, $blockBytes), $cost, $blockSize);
        }

        return hash_pbkdf2('sha256', $password, $mixed, 1, $length, true);
    }

    /**
     * @return array{cost: int<2, max>, blockSize: int<1, max>, parallelism: int<1, max>, salt: string, hash: string}|null
     */
    private static function parse(string $stored): ?array
    {
        $parts = explode('$', $stored);
        if (count($parts) !== 6 || $parts[0] !== 'scrypt') {
            return null;
        }
        foreach ([1, 2, 3] as $position) {
            if (! ctype_digit($parts[$position])) {
                return null;
            }
        }
        [$cost, $blockSize, $parallelism] = [(int) $parts[1], (int) $parts[2], (int) $parts[3]];
        // The cost must be a power of two (RFC 7914), and within the limits the old CRM used.
        if ($cost < 2 || $cost > self::MAX_COST || ($cost & ($cost - 1)) !== 0
            || $blockSize < 1 || $blockSize > self::MAX_BLOCK_SIZE
            || $parallelism < 1 || $parallelism > self::MAX_PARALLELISM) {
            return null;
        }
        $salt = self::decode($parts[4]);
        $hash = self::decode($parts[5]);
        if ($salt === null || $hash === null) {
            return null;
        }

        return ['cost' => $cost, 'blockSize' => $blockSize, 'parallelism' => $parallelism, 'salt' => $salt, 'hash' => $hash];
    }

    private static function decode(string $text): ?string
    {
        $bytes = base64_decode(strtr($text, '-_', '+/'), true);

        return $bytes === false ? null : $bytes;
    }

    private static function roMix(string $block, int $cost, int $blockSize): string
    {
        /** @var list<int> $words */
        $words = array_values(unpack('V*', $block) ?: []);
        $lastBlockStart = 32 * $blockSize - 16;
        $store = [];
        for ($step = 0; $step < $cost; $step++) {
            $store[$step] = pack('V*', ...$words);
            $words = self::blockMix($words, $blockSize);
        }
        $mask = $cost - 1;
        for ($step = 0; $step < $cost; $step++) {
            /** @var array<int, int> $stored */
            $stored = unpack('V*', $store[$words[$lastBlockStart] & $mask]) ?: [];
            $position = 1;
            foreach ($words as $index => $word) {
                $words[$index] = $word ^ $stored[$position++];
            }
            $words = self::blockMix($words, $blockSize);
        }

        return pack('V*', ...$words);
    }

    /**
     * @param  list<int>  $words
     * @return list<int>
     */
    private static function blockMix(array $words, int $blockSize): array
    {
        $previous = array_slice($words, (2 * $blockSize - 1) * 16, 16);
        $even = [];
        $odd = [];
        for ($chunk = 0; $chunk < 2 * $blockSize; $chunk++) {
            $current = array_slice($words, $chunk * 16, 16);
            for ($index = 0; $index < 16; $index++) {
                $previous[$index] ^= $current[$index];
            }
            $previous = self::salsa8($previous);
            if ($chunk % 2 === 0) {
                array_push($even, ...$previous);
            } else {
                array_push($odd, ...$previous);
            }
        }

        return [...$even, ...$odd];
    }

    /**
     * Salsa20/8 core, with the rounds written out (a loop over index tables is about twice as slow in PHP).
     *
     * @param  array<int, int>  $in
     * @return list<int>
     */
    private static function salsa8(array $in): array
    {
        [$x0, $x1, $x2, $x3, $x4, $x5, $x6, $x7, $x8, $x9, $x10, $x11, $x12, $x13, $x14, $x15] = $in;
        for ($round = 0; $round < 4; $round++) {
            $t = ($x0 + $x12) & self::MASK;
            $x4 ^= (($t << 7) | ($t >> 25)) & self::MASK;
            $t = ($x4 + $x0) & self::MASK;
            $x8 ^= (($t << 9) | ($t >> 23)) & self::MASK;
            $t = ($x8 + $x4) & self::MASK;
            $x12 ^= (($t << 13) | ($t >> 19)) & self::MASK;
            $t = ($x12 + $x8) & self::MASK;
            $x0 ^= (($t << 18) | ($t >> 14)) & self::MASK;
            $t = ($x5 + $x1) & self::MASK;
            $x9 ^= (($t << 7) | ($t >> 25)) & self::MASK;
            $t = ($x9 + $x5) & self::MASK;
            $x13 ^= (($t << 9) | ($t >> 23)) & self::MASK;
            $t = ($x13 + $x9) & self::MASK;
            $x1 ^= (($t << 13) | ($t >> 19)) & self::MASK;
            $t = ($x1 + $x13) & self::MASK;
            $x5 ^= (($t << 18) | ($t >> 14)) & self::MASK;
            $t = ($x10 + $x6) & self::MASK;
            $x14 ^= (($t << 7) | ($t >> 25)) & self::MASK;
            $t = ($x14 + $x10) & self::MASK;
            $x2 ^= (($t << 9) | ($t >> 23)) & self::MASK;
            $t = ($x2 + $x14) & self::MASK;
            $x6 ^= (($t << 13) | ($t >> 19)) & self::MASK;
            $t = ($x6 + $x2) & self::MASK;
            $x10 ^= (($t << 18) | ($t >> 14)) & self::MASK;
            $t = ($x15 + $x11) & self::MASK;
            $x3 ^= (($t << 7) | ($t >> 25)) & self::MASK;
            $t = ($x3 + $x15) & self::MASK;
            $x7 ^= (($t << 9) | ($t >> 23)) & self::MASK;
            $t = ($x7 + $x3) & self::MASK;
            $x11 ^= (($t << 13) | ($t >> 19)) & self::MASK;
            $t = ($x11 + $x7) & self::MASK;
            $x15 ^= (($t << 18) | ($t >> 14)) & self::MASK;
            $t = ($x0 + $x3) & self::MASK;
            $x1 ^= (($t << 7) | ($t >> 25)) & self::MASK;
            $t = ($x1 + $x0) & self::MASK;
            $x2 ^= (($t << 9) | ($t >> 23)) & self::MASK;
            $t = ($x2 + $x1) & self::MASK;
            $x3 ^= (($t << 13) | ($t >> 19)) & self::MASK;
            $t = ($x3 + $x2) & self::MASK;
            $x0 ^= (($t << 18) | ($t >> 14)) & self::MASK;
            $t = ($x5 + $x4) & self::MASK;
            $x6 ^= (($t << 7) | ($t >> 25)) & self::MASK;
            $t = ($x6 + $x5) & self::MASK;
            $x7 ^= (($t << 9) | ($t >> 23)) & self::MASK;
            $t = ($x7 + $x6) & self::MASK;
            $x4 ^= (($t << 13) | ($t >> 19)) & self::MASK;
            $t = ($x4 + $x7) & self::MASK;
            $x5 ^= (($t << 18) | ($t >> 14)) & self::MASK;
            $t = ($x10 + $x9) & self::MASK;
            $x11 ^= (($t << 7) | ($t >> 25)) & self::MASK;
            $t = ($x11 + $x10) & self::MASK;
            $x8 ^= (($t << 9) | ($t >> 23)) & self::MASK;
            $t = ($x8 + $x11) & self::MASK;
            $x9 ^= (($t << 13) | ($t >> 19)) & self::MASK;
            $t = ($x9 + $x8) & self::MASK;
            $x10 ^= (($t << 18) | ($t >> 14)) & self::MASK;
            $t = ($x15 + $x14) & self::MASK;
            $x12 ^= (($t << 7) | ($t >> 25)) & self::MASK;
            $t = ($x12 + $x15) & self::MASK;
            $x13 ^= (($t << 9) | ($t >> 23)) & self::MASK;
            $t = ($x13 + $x12) & self::MASK;
            $x14 ^= (($t << 13) | ($t >> 19)) & self::MASK;
            $t = ($x14 + $x13) & self::MASK;
            $x15 ^= (($t << 18) | ($t >> 14)) & self::MASK;
        }

        return [
            ($in[0] + $x0) & self::MASK, ($in[1] + $x1) & self::MASK, ($in[2] + $x2) & self::MASK, ($in[3] + $x3) & self::MASK,
            ($in[4] + $x4) & self::MASK, ($in[5] + $x5) & self::MASK, ($in[6] + $x6) & self::MASK, ($in[7] + $x7) & self::MASK,
            ($in[8] + $x8) & self::MASK, ($in[9] + $x9) & self::MASK, ($in[10] + $x10) & self::MASK, ($in[11] + $x11) & self::MASK,
            ($in[12] + $x12) & self::MASK, ($in[13] + $x13) & self::MASK, ($in[14] + $x14) & self::MASK, ($in[15] + $x15) & self::MASK,
        ];
    }
}
