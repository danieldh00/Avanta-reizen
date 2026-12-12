<?php

namespace Tests\Feature\Identity;

use App\Domains\Identity\LegacyScryptHasher;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * A user taken over from the previous CRM logs in with the old password and gets a bcrypt hash at that login
 * (docs/adr/0011). The hash is the one the old app made for the password "Wachtwoord-1" (cost 2^10 to keep the test fast).
 */
class LegacyPasswordLoginTest extends TestCase
{
    use RefreshDatabase;

    private const OLD_HASH = 'scrypt$1024$8$1$MDEyMzQ1Njc4OWFiY2RlZg$iOg4sO-I24GvjuTgT7ofec-HytYYNBRZYO64UgF_K7NjSQO3KJAqAQMt4lKyFYN76mVjx4mhabEQEPYbAvzf8Q';

    private function storedPassword(User $user): string
    {
        $stored = DB::table('users')->where('id', $user->id)->value('password');
        $this->assertIsString($stored);

        return $stored;
    }

    private function userWithOldHash(): User
    {
        $user = User::factory()->create(['email' => 'oud@example.com']);
        $user->forceFill(['role' => Role::Office])->save();
        // Written past the model: the "hashed" cast would hash it again.
        DB::table('users')->where('id', $user->id)->update(['password' => self::OLD_HASH]);

        return $user->refresh();
    }

    public function test_the_old_password_works_and_is_replaced_by_a_bcrypt_hash(): void
    {
        $user = $this->userWithOldHash();

        $this->postJson('/api/auth/login', ['email' => 'oud@example.com', 'password' => 'Wachtwoord-1'])->assertSuccessful();

        $stored = $this->storedPassword($user);
        $this->assertStringStartsWith('$2y$', $stored);
        $this->assertTrue(Hash::check('Wachtwoord-1', $stored));
        $this->assertFalse(Hash::needsRehash($stored));
    }

    public function test_a_wrong_password_leaves_the_old_hash_alone(): void
    {
        $user = $this->userWithOldHash();

        $this->postJson('/api/auth/login', ['email' => 'oud@example.com', 'password' => 'Verkeerd-wachtwoord-1'])->assertUnprocessable();

        $this->assertSame(self::OLD_HASH, $this->storedPassword($user));
    }

    public function test_an_old_hash_always_needs_a_rehash_and_a_bcrypt_hash_does_not(): void
    {
        $this->assertTrue(Hash::needsRehash(self::OLD_HASH));
        $this->assertFalse(Hash::needsRehash(Hash::make('iets')));
        $this->assertTrue(Hash::check('Wachtwoord-1', self::OLD_HASH));
    }

    public function test_slow_checks_are_limited_per_user_and_one_user_does_not_block_another(): void
    {
        $otherHash = 'scrypt$1024$8$1$MDEyMzQ1Njc4OWFiY2RlZg$'.substr(self::OLD_HASH, strrpos(self::OLD_HASH, '$') + 1);
        $otherHash = str_replace('MDEyMzQ1Njc4OWFiY2RlZg', 'YWJjZGVmZ2hpamtsbW5vcA', $otherHash);
        $clear = function () use ($otherHash): void {
            RateLimiter::clear(LegacyScryptHasher::LIMIT_KEY);
            RateLimiter::clear(LegacyScryptHasher::userKey(self::OLD_HASH, '127.0.0.1'));
            RateLimiter::clear(LegacyScryptHasher::userKey($otherHash, '127.0.0.1'));
        };
        $clear();
        for ($attempt = 0; $attempt < LegacyScryptHasher::SLOW_CHECKS_PER_USER_PER_MINUTE; $attempt++) {
            $this->assertFalse(Hash::check('verkeerd-'.$attempt, self::OLD_HASH));
        }

        // Past the per-user ceiling even the right password fails for that user, but another user is not affected.
        $this->assertFalse(Hash::check('Wachtwoord-1', self::OLD_HASH));
        $this->assertFalse(Hash::check('verkeerd', $otherHash));
        $this->assertSame(3, RateLimiter::remaining(LegacyScryptHasher::userKey($otherHash, '127.0.0.1'), 4));

        // The same user from another address is not locked out by the attacker's attempts.
        $this->assertFalse(Hash::check('Wachtwoord-1', self::OLD_HASH));
        $this->app['request']->server->set('REMOTE_ADDR', '203.0.113.9');
        $this->assertTrue(Hash::check('Wachtwoord-1', self::OLD_HASH));

        $this->app['request']->server->set('REMOTE_ADDR', '127.0.0.1');
        $clear();
        $this->assertTrue(Hash::check('Wachtwoord-1', self::OLD_HASH));
    }

    public function test_the_server_wide_ceiling_stops_slow_checks(): void
    {
        RateLimiter::clear(LegacyScryptHasher::LIMIT_KEY);
        RateLimiter::clear(LegacyScryptHasher::userKey(self::OLD_HASH, '127.0.0.1'));
        for ($attempt = 0; $attempt < LegacyScryptHasher::SLOW_CHECKS_PER_MINUTE; $attempt++) {
            RateLimiter::hit(LegacyScryptHasher::LIMIT_KEY, 60);
        }

        $this->assertFalse(Hash::check('Wachtwoord-1', self::OLD_HASH));
        RateLimiter::clear(LegacyScryptHasher::LIMIT_KEY);
        RateLimiter::clear(LegacyScryptHasher::userKey(self::OLD_HASH, '127.0.0.1'));
    }
}
