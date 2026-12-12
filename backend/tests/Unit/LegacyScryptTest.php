<?php

namespace Tests\Unit;

use App\Domains\Identity\LegacyScrypt;
use PHPUnit\Framework\TestCase;

/**
 * The scrypt of the previous CRM in plain PHP. The hashes below were made by the old app (Node `crypto.scrypt`, the
 * same code as app/src/crm/passwords.js), so a match here is proof that old passwords keep working.
 */
class LegacyScryptTest extends TestCase
{
    private const CHEAP = 'scrypt$1024$8$1$MDEyMzQ1Njc4OWFiY2RlZg$iOg4sO-I24GvjuTgT7ofec-HytYYNBRZYO64UgF_K7NjSQO3KJAqAQMt4lKyFYN76mVjx4mhabEQEPYbAvzf8Q';

    /** Cost 2^15 as the old app uses it; the password starts with the ligature U+FB01, which NFKC turns into "fi". */
    private const CURRENT = 'scrypt$32768$8$1$MDEyMzQ1Njc4OWFiY2RlZg$1c8x4UOgelTQK9y5dQtVnvwgW_Omkoql6F4GnWHOloLC4RMj4a9xMvpD_4sRorMyI9TsEMDdpwgcZefcgnbq6g';

    public function test_a_hash_made_by_the_old_app_matches_its_password(): void
    {
        $this->assertTrue(LegacyScrypt::verify('Wachtwoord-1', self::CHEAP));
        $this->assertFalse(LegacyScrypt::verify('Wachtwoord-2', self::CHEAP));
    }

    public function test_the_password_is_normalised_like_the_old_app_does(): void
    {
        $this->assertTrue(LegacyScrypt::verify("\u{FB01}jn ë!", self::CURRENT));
        $this->assertTrue(LegacyScrypt::verify('fijn ë!', self::CURRENT), 'NFKC makes the ligature and "fi" the same password');
    }

    public function test_only_old_hashes_are_recognised(): void
    {
        $this->assertTrue(LegacyScrypt::isLegacy(self::CHEAP));
        $this->assertFalse(LegacyScrypt::isLegacy('$2y$12$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ012345'));
        $this->assertFalse(LegacyScrypt::isLegacy(null));
        $this->assertTrue(LegacyScrypt::isWellFormed(self::CHEAP));
    }

    public function test_a_hash_that_cannot_be_read_never_matches(): void
    {
        foreach ([
            'scrypt$1024$8$1$MDEy$',                 // no hash
            'scrypt$1000$8$1$MDEyMzQ1$AAAA',         // cost is not a power of two
            'scrypt$1073741824$8$1$MDEyMzQ1$AAAA',   // cost above the limit (memory)
            'scrypt$1024$8$99$MDEyMzQ1$AAAA',        // parallelism above the limit
            'scrypt$1024$x$1$MDEyMzQ1$AAAA',         // not a number
            'scrypt$1024$8$1$MDEyMzQ1$AAAA$extra',   // too many parts
            'scrypt$1024$8$1$MDEyMzQ1$AAAA',         // hash is not 64 bytes
        ] as $broken) {
            $this->assertFalse(LegacyScrypt::verify('Wachtwoord-1', $broken), $broken);
        }
        $this->assertFalse(LegacyScrypt::isWellFormed('scrypt$1000$8$1$MDEyMzQ1$AAAA'));
    }

    public function test_a_password_longer_than_the_old_app_accepted_is_refused_without_computing(): void
    {
        $this->assertFalse(LegacyScrypt::verify(str_repeat('a', 201), self::CHEAP));
    }
}
