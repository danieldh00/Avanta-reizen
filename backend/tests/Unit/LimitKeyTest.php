<?php

namespace Tests\Unit;

use App\Support\Http\LimitKey;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Rate limit keys: IPv6 per /64, IPv4 as it is, and input that is no text. */
class LimitKeyTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function addresses(): array
    {
        return [
            'IPv4' => ['203.0.113.9', '203.0.113.9'],
            'IPv6' => ['2001:db8:1:2:aaaa:bbbb:cccc:dddd', '2001:db8:1:2::/64'],
            'another address in the same network' => ['2001:db8:1:2::1', '2001:db8:1:2::/64'],
            'another network' => ['2001:db8:1:3::1', '2001:db8:1:3::/64'],
            'IPv4 written as IPv6' => ['::ffff:203.0.113.9', '203.0.113.9'],
            'no address' => ['', ''],
        ];
    }

    #[DataProvider('addresses')]
    public function test_an_address_becomes_a_key(string $address, string $key): void
    {
        $this->assertSame($key, LimitKey::network($address));
    }

    public function test_the_email_key_is_lower_case_and_safe_for_a_list(): void
    {
        $this->assertSame('kim@example.com', LimitKey::email(new Request(['email' => ' Kim@Example.com '])));
        $this->assertSame('', LimitKey::email(new Request(['email' => ['a', 'b']])));
        $this->assertSame('', LimitKey::email(new Request));
    }
}
